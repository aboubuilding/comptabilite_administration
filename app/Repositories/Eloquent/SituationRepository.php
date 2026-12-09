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
    /** Mesure → type de phase du circuit. */
    public const TYPES = ['engage' => 'engagement', 'mandate' => 'ordonnancement', 'paye' => 'decaissement'];

    public function lignes(array $filtres = []): Collection
    {
        $positions = [];
        $vide = ['credit' => '0.00', 'engage' => '0.00', 'mandate' => '0.00', 'paye' => '0.00', 'attente' => '0.00'];
        $meta = ['l.id as ligne_id', 'l.code as ligne_code', 'l.libelle as ligne_libelle', 'l.ptba_id', 'l.ptba_element_id', 'l.exercice_id', 'l.categorie_depense_id', 'l.direction_id as ligne_direction'];

        // Crédits en vigueur
        $credits = $this->requeteCredits($filtres)->get(array_merge($meta, ['c.source_id', 'c.montant', 'p.direction_id as ptba_direction']));
        foreach ($credits as $c) {
            $cle = $c->ligne_id.':'.$c->source_id;
            $positions[$cle] ??= $this->entete($c, $c->ptba_direction ?? $c->ligne_direction) + $vide;
            $positions[$cle]['credit'] = Argent::plus($positions[$cle]['credit'], (string) $c->montant);
        }

        foreach (array_keys(self::TYPES) as $mesure) {
            foreach ($this->operations($mesure, $filtres)->get(array_merge($meta, ['e.source_id', 'e.direction_id as operation_direction', DB::raw('o.montant as montant')])) as $o) {
                $cle = $o->ligne_id.':'.$o->source_id;
                $positions[$cle] ??= $this->entete($o, $o->operation_direction) + $vide;
                $positions[$cle][$mesure] = Argent::plus($positions[$cle][$mesure], (string) $o->montant);
            }
        }

        // Décaissements saisis mais pas encore validés : réservés, hors cumul (information).
        foreach ($this->operations('paye', $filtres, 'en_attente')->get(array_merge($meta, ['e.source_id', 'e.direction_id as operation_direction', DB::raw('o.montant as montant')])) as $o) {
            $cle = $o->ligne_id.':'.$o->source_id;
            $positions[$cle] ??= $this->entete($o, $o->operation_direction) + $vide;
            $positions[$cle]['attente'] = Argent::plus($positions[$cle]['attente'], (string) $o->montant);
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

    /**
     * Événements validés d'une mesure (alias o), joints à leur dépense (alias e) et à la ligne (alias l).
     * Une rectification ou une annulation compte à sa propre date.
     */
    private function operations(string $mesure, array $filtres, string $statut = 'valide'): Builder
    {
        $q = DB::table('evenements as o')->join('operations as e', 'e.id', '=', 'o.operation_id')
            ->join('lignes_budgetaires as l', 'l.id', '=', 'e.ligne_budgetaire_id')->leftJoin('ptbas as p', 'p.id', '=', 'l.ptba_id')
            ->where('o.organisation_id', Tenant::exiger())->where('o.statut', $statut)->where('o.type_phase', self::TYPES[$mesure])
            ->when($filtres['date_du'] ?? null, fn ($q, $d) => $q->whereDate('o.date_evenement', '>=', $d))
            ->when($filtres['date_au'] ?? null, fn ($q, $d) => $q->whereDate('o.date_evenement', '<=', $d))
            // Inscription au PIP : notion indépendante du rattachement au PTBA.
            ->when(filled($filtres['pip'] ?? null), fn ($q) => $q->where('e.inscrit_pip', $filtres['pip'] === 'oui'));

        return $this->portee($q, $filtres, 'e.source_id', 'e.direction_id');
    }

    /** Crédits en vigueur (alias c, l, p), selon les mêmes critères que la situation. */
    private function requeteCredits(array $filtres): Builder
    {
        return $this->portee(DB::table('credits as c')->join('lignes_budgetaires as l', 'l.id', '=', 'c.ligne_budgetaire_id')
            ->leftJoin('ptbas as p', 'p.id', '=', 'l.ptba_id')->where('c.organisation_id', Tenant::exiger())
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNotNull('l.ptba_id')->whereColumn('c.ptba_version_id', 'p.version_en_vigueur_id')->whereIn('p.statut', StatutPtba::EXECUTOIRES))
                ->orWhere(fn ($q) => $q->whereNull('l.ptba_id')->whereNull('c.ptba_version_id'))), $filtres, 'c.source_id', 'l.direction_id');
    }

    /** Restreint à l'élément du PTBA choisi et à ses descendants. */
    private function sousArbreDe(Builder $q, array $filtres): Builder
    {
        return $q->when(! empty($filtres['element_id']), fn ($q) => $q->whereIn('l.ptba_element_id', $this->sousArbre((int) $filtres['element_id']) ?: [0]));
    }

    public function detailEvenements(string $mesure, array $filtres, int $parPage = 25): array
    {
        [$type, $statut] = $mesure === 'attente' ? ['paye', 'en_attente'] : [$mesure, 'valide'];
        $q = $this->sousArbreDe($this->operations($type, $filtres, $statut), $filtres);
        $total = Argent::str((string) ((clone $q)->sum('o.montant') ?: '0'));
        $page = $q->leftJoin('circuit_phases as cp', 'cp.id', '=', 'o.circuit_phase_id')->leftJoin('devises as d', 'd.id', '=', 'o.devise_id')
            ->orderBy('o.date_evenement')->orderBy('o.id')->paginate($parPage, [
                'o.id as evenement_id', 'o.operation_id', 'e.reference', 'e.objet', 'e.beneficiaire', 'o.nature', 'o.date_evenement', 'o.montant', 'o.devise_id',
                'o.montant_devise', 'o.taux', 'o.statut', 'cp.libelle as phase_libelle', 'd.code as devise_code', 'l.code as ligne_code', 'e.source_id',
            ]);

        return ['total' => $total, 'page' => $page];
    }

    public function detailCredits(array $filtres, int $parPage = 25): array
    {
        $q = $this->sousArbreDe($this->requeteCredits($filtres), $filtres);
        $total = Argent::str((string) ((clone $q)->sum('c.montant') ?: '0'));
        $page = $q->orderBy('l.code')->orderBy('c.source_id')->paginate($parPage, [
            'c.id as credit_id', 'l.id as ligne_id', 'l.code as ligne_code', 'l.libelle as ligne_libelle', 'c.source_id', 'c.montant',
        ]);

        return ['total' => $total, 'page' => $page];
    }

    private function portee(Builder $q, array $f, string $colonneSource, string $colonneDirectionHors): Builder
    {
        $direction = DB::raw('COALESCE(p.direction_id, '.$colonneDirectionHors.')');

        return $q
            ->when($f['exercice_id'] ?? null, fn ($q, $v) => $q->where('l.exercice_id', $v))
            ->when($f['ptba_id'] ?? null, fn ($q, $v) => $q->where('l.ptba_id', $v))
            ->when($f['ligne_id'] ?? null, fn ($q, $v) => $q->where('l.id', $v))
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
            ->groupBy('l.ptba_element_id')->groupByRaw('MONTH(o.date_evenement)')
            ->selectRaw('l.ptba_element_id as element, MONTH(o.date_evenement) as mois, SUM(o.montant) as total')->get() as $r) {
            $resultat[(int) $r->element][(int) $r->mois] = Argent::str((string) $r->total);
        }

        return $resultat;
    }

    public function mensuel(array $filtres = []): array
    {
        $series = [];
        $retenus = ! empty($filtres['element_id']) ? $this->sousArbre((int) $filtres['element_id']) : null;
        foreach (array_keys(self::TYPES) as $mesure) {
            $series[$mesure] = array_fill(1, 12, '0.00');
            $lignes = $this->operations($mesure, $filtres)
                ->when($retenus !== null, fn ($q) => $q->whereIn('l.ptba_element_id', $retenus ?: [0]))
                ->groupByRaw('MONTH(o.date_evenement)')->selectRaw('MONTH(o.date_evenement) as mois, SUM(o.montant) as total')->get();
            foreach ($lignes as $l) {
                $series[$mesure][(int) $l->mois] = Argent::str((string) $l->total);
            }
        }

        return $series;
    }
}
