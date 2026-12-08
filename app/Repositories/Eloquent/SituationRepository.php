<?php

namespace App\Repositories\Eloquent;

use App\Enums\StatutPtba;
use App\Models\ElementVersion;
use App\Models\Ptba;
use App\Models\PtbaElement;
use App\Models\SourceFinancement;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Support\Argent;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Requêtes d'agrégation : le filtre d'organisation est appliqué explicitement sur chaque table de tête. */
class SituationRepository implements SituationRepositoryInterface
{
    private const VALIDES = ['valide', 'confirme'];

    public function lignes(array $filtres = []): Collection
    {
        $positions = [];
        $vide = ['credit' => '0.00', 'engage' => '0.00', 'mandate' => '0.00', 'paye' => '0.00'];
        $meta = ['l.id as ligne_id', 'l.code as ligne_code', 'l.libelle as ligne_libelle', 'l.ptba_id', 'l.ptba_element_id', 'l.exercice_id', 'l.categorie_depense_id', 'l.direction_id as ligne_direction'];

        // Crédits en vigueur
        $credits = $this->portee(DB::table('credits as c')->join('lignes_budgetaires as l', 'l.id', '=', 'c.ligne_budgetaire_id')
            ->leftJoin('ptbas as p', 'p.id', '=', 'l.ptba_id')->where('c.organisation_id', Tenant::exiger())
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNotNull('l.ptba_id')->whereColumn('c.ptba_version_id', 'p.version_en_vigueur_id')->whereIn('p.statut', StatutPtba::EXECUTOIRES))
                ->orWhere(fn ($q) => $q->whereNull('l.ptba_id')->whereNull('c.ptba_version_id'))), $filtres, 'c.source_id', 'l.direction_id')
            ->get(array_merge($meta, ['c.source_id', 'c.montant', 'p.direction_id as ptba_direction']));
        foreach ($credits as $c) {
            $cle = $c->ligne_id.':'.$c->source_id;
            $positions[$cle] ??= $this->entete($c, $c->ptba_direction ?? $c->ligne_direction) + $vide;
            $positions[$cle]['credit'] = Argent::plus($positions[$cle]['credit'], (string) $c->montant);
        }

        foreach (['engage', 'degage', 'mandate', 'paye'] as $mesure) {
            foreach ($this->operations($mesure, $filtres)->get(array_merge($meta, ['e.source_id', 'e.direction_id as engagement_direction', DB::raw('o.montant as montant')])) as $o) {
                $cle = $o->ligne_id.':'.$o->source_id;
                $positions[$cle] ??= $this->entete($o, $o->engagement_direction) + $vide;
                $colonne = $mesure === 'degage' ? 'engage' : $mesure;
                $positions[$cle][$colonne] = $mesure === 'degage'
                    ? Argent::moins($positions[$cle][$colonne], (string) $o->montant)
                    : Argent::plus($positions[$cle][$colonne], (string) $o->montant);
            }
        }

        $lignes = collect(array_values($positions));
        if (! empty($filtres['element_id'])) {
            $retenus = $this->sousArbre((int) $filtres['element_id']);
            $lignes = $lignes->filter(fn ($l) => in_array($l['element_id'], $retenus, true))->values();
        }

        return $lignes->sortBy(['ligne_code', 'source_id'])->values();
    }

    private function entete(object $r, ?int $direction): array
    {
        return [
            'ligne_id' => (int) $r->ligne_id, 'ligne_code' => $r->ligne_code, 'ligne_libelle' => $r->ligne_libelle,
            'source_id' => (int) $r->source_id, 'ptba_id' => $r->ptba_id ? (int) $r->ptba_id : null,
            'rattachement' => $r->ptba_id ? 'ptba' : 'hors_ptba', 'exercice_id' => (int) $r->exercice_id,
            'element_id' => $r->ptba_element_id ? (int) $r->ptba_element_id : null,
            'categorie_id' => $r->categorie_depense_id ? (int) $r->categorie_depense_id : null,
            'direction_id' => $direction ? (int) $direction : null,
        ];
    }

    /** Opérations d'une mesure, jointes à l'engagement (alias e) et à la ligne (alias l) ; l'opération porte l'alias o. */
    private function operations(string $mesure, array $filtres): Builder
    {
        [$table, $statuts, $date] = match ($mesure) {
            'engage' => ['engagements', self::VALIDES, 'o.date_engagement'],
            'degage' => ['degagements', self::VALIDES, 'o.valide_le'],
            'mandate' => ['mandatements', self::VALIDES, 'o.date_mandat'],
            'paye' => ['decaissements', ['confirme'], 'o.date_paiement'],
        };
        $q = DB::table($table.' as o');
        match ($mesure) {
            'engage' => $q->join('engagements as e', 'e.id', '=', 'o.id'),
            'degage', 'mandate' => $q->join('engagements as e', 'e.id', '=', 'o.engagement_id'),
            'paye' => $q->join('mandatements as m', 'm.id', '=', 'o.mandatement_id')->join('engagements as e', 'e.id', '=', 'm.engagement_id'),
        };
        $q->join('lignes_budgetaires as l', 'l.id', '=', 'e.ligne_budgetaire_id')->leftJoin('ptbas as p', 'p.id', '=', 'l.ptba_id')
            ->where('o.organisation_id', Tenant::exiger())->whereIn('o.statut', $statuts)
            ->when($mesure === 'degage', fn ($q) => $q->where('e.statut', 'valide'))
            ->when($filtres['date_du'] ?? null, fn ($q, $d) => $q->whereDate($date, '>=', $d))
            ->when($filtres['date_au'] ?? null, fn ($q, $d) => $q->whereDate($date, '<=', $d))
            // Inscription au PIP : notion indépendante du rattachement au PTBA.
            ->when(filled($filtres['pip'] ?? null), fn ($q) => $q->where('e.inscrit_pip', $filtres['pip'] === 'oui'));

        return $this->portee($q, $filtres, 'e.source_id', 'e.direction_id');
    }

    private function portee(Builder $q, array $f, string $colonneSource, string $colonneDirectionHors): Builder
    {
        $direction = DB::raw('COALESCE(p.direction_id, '.$colonneDirectionHors.')');

        return $q
            ->when($f['exercice_id'] ?? null, fn ($q, $v) => $q->where('l.exercice_id', $v))
            ->when($f['ptba_id'] ?? null, fn ($q, $v) => $q->where('l.ptba_id', $v))
            ->when($f['direction_id'] ?? null, fn ($q, $v) => $q->where($direction, $v))
            ->when(isset($f['directions']), fn ($q) => $q->whereIn($direction, $f['directions'] ?: [0]))
            ->when($f['source_id'] ?? null, fn ($q, $v) => $q->where($colonneSource, $v))
            ->when($f['bailleur_id'] ?? null, fn ($q, $v) => $q->whereIn($colonneSource, SourceFinancement::where('bailleur_id', $v)->pluck('id')))
            ->when(($f['rattachement'] ?? null) === 'ptba', fn ($q) => $q->whereNotNull('l.ptba_id'))
            ->when(($f['rattachement'] ?? null) === 'hors_ptba', fn ($q) => $q->whereNull('l.ptba_id'));
    }

    /** Identifiants d'un élément et de ses descendants dans la version en vigueur. */
    private function sousArbre(int $elementId): array
    {
        $element = PtbaElement::find($elementId);
        if (! $element) {
            return [];
        }
        $version = Ptba::find($element->ptba_id)?->version_en_vigueur_id;
        $noeuds = ElementVersion::where('ptba_version_id', $version ?? 0)->get();
        $ids = [$elementId];
        for ($i = 0; $i < count($ids); $i++) {
            array_push($ids, ...$noeuds->where('parent_element_id', $ids[$i])->pluck('ptba_element_id')->all());
        }

        return $ids;
    }

    public function payeParElementEtMois(array $filtres = []): array
    {
        $resultat = [];
        foreach ($this->operations('paye', $filtres)->whereNotNull('l.ptba_element_id')
            ->groupBy('l.ptba_element_id')->groupByRaw('MONTH(o.date_paiement)')
            ->selectRaw('l.ptba_element_id as element, MONTH(o.date_paiement) as mois, SUM(o.montant) as total')->get() as $r) {
            $resultat[(int) $r->element][(int) $r->mois] = Argent::str((string) $r->total);
        }

        return $resultat;
    }

    public function mensuel(array $filtres = []): array
    {
        $series = [];
        $retenus = ! empty($filtres['element_id']) ? $this->sousArbre((int) $filtres['element_id']) : null;
        foreach (['engage' => 'o.date_engagement', 'mandate' => 'o.date_mandat', 'paye' => 'o.date_paiement'] as $mesure => $date) {
            $series[$mesure] = array_fill(1, 12, '0.00');
            $lignes = $this->operations($mesure, $filtres)
                ->when($retenus !== null, fn ($q) => $q->whereIn('l.ptba_element_id', $retenus ?: [0]))
                ->groupByRaw("MONTH($date)")->selectRaw("MONTH($date) as mois, SUM(o.montant) as total")->get();
            foreach ($lignes as $l) {
                $series[$mesure][(int) $l->mois] = Argent::str((string) $l->total);
            }
        }
        // Les dégagements validés réduisent l'engagé du mois de leur validation.
        foreach ($this->operations('degage', $filtres)->when($retenus !== null, fn ($q) => $q->whereIn('l.ptba_element_id', $retenus ?: [0]))
            ->groupByRaw('MONTH(o.valide_le)')->selectRaw('MONTH(o.valide_le) as mois, SUM(o.montant) as total')->get() as $d) {
            $series['engage'][(int) $d->mois] = Argent::moins($series['engage'][(int) $d->mois], (string) $d->total);
        }

        return $series;
    }
}
