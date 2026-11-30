<?php

namespace App\Services\Ptba;

use App\Models\Marche;
use App\Models\Ptba;
use App\Models\PtbaVersion;
use App\Models\SourceFinancement;
use App\Models\Tdr;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;
use Illuminate\Support\Collection;

/**
 * Déclinaison d'un PTBA : le budget se saisit sur les lignes des activités et se cumule vers les composantes,
 * dont l'enveloppe est le plafond. Chaque niveau porte son exécution, ses TDR et marchés et ses résultats.
 */
class ArbreBudgetaire
{
    private const MESURES = ['cout', 'credit', 'ouvert', 'engage', 'mandate', 'paye', 'elements', 'initial'];

    public function __construct(private readonly CreditRepositoryInterface $credits, private readonly EnveloppeComposante $enveloppes,
        private readonly SuiviPhysiqueService $suivi) {}

    /**
     * @param  Collection  $situation  lignes de situation du PTBA (crédits en vigueur et opérations)
     * @return array{racines: list<array>, total: array, hors_arbre: array, initial: ?PtbaVersion}
     */
    public function construire(Ptba $ptba, PtbaVersion $version, Collection $situation): array
    {
        $noeuds = $version->elements()->with(['element', 'responsable'])->get();
        $couts = $version->couts()->with('ligne')->get();
        $credits = $version->credits()->get()->groupBy('ligne_budgetaire_id');
        $presents = $noeuds->pluck('ptba_element_id')->flip();
        $codesSources = SourceFinancement::pluck('code', 'id');
        $initial = $ptba->budgetInitial();

        // Montants propres à chaque élément (clé 0 : hors de l'arbre affiché).
        $propres = [];
        $ajouter = function (?int $element, string $mesure, string $montant) use (&$propres, $presents) {
            $cle = $element !== null && $presents->has($element) ? $element : 0;
            $propres[$cle] ??= $this->zero();
            $propres[$cle][$mesure] = Argent::plus($propres[$cle][$mesure], $montant);
        };
        $lignes = [];
        foreach ($couts->sortBy('ligne.code') as $c) {
            $cr = $credits->get($c->ligne_budgetaire_id) ?? collect();
            $ajouter($c->ligne->ptba_element_id, 'cout', (string) $c->cout_prevu);
            $ajouter($c->ligne->ptba_element_id, 'credit', Argent::somme($cr->pluck('montant')));
            $lignes[$c->ligne->ptba_element_id][] = ['code' => $c->ligne->code, 'libelle' => $c->ligne->libelle, 'cout' => $c->cout_prevu,
                'credits' => $cr->map(fn ($x) => ['source' => $codesSources[$x->source_id], 'montant' => $x->montant])->values()->all()];
        }
        if ($initial) {
            foreach ($initial->couts()->with('ligne')->get() as $c) {
                $ajouter($c->ligne->ptba_element_id, 'initial', (string) $c->cout_prevu);
            }
        }
        foreach ($situation as $l) {
            foreach (['engage', 'mandate', 'paye'] as $m) {
                $ajouter($l['element_id'], $m, $l[$m]);
            }
            $ajouter($l['element_id'], 'ouvert', $l['credit']);
        }

        $tdrs = Tdr::with('responsable')->where('ptba_id', $ptba->id)->orderBy('reference')->get();
        $marches = Marche::with(['fournisseur', 'avenants'])->whereIn('activite_element_id', $presents->keys())->orderBy('reference')->get();
        $suiviTdr = $this->credits->avancement('tdr_id', $tdrs->pluck('id')->all());
        $suiviMarche = $this->credits->avancement('marche_id', $marches->pluck('id')->all());
        foreach ($tdrs->where('statut', 'actif') as $t) {
            $ajouter($t->activite_element_id, 'elements', $t->montant);
        }
        foreach ($marches->whereNotIn('statut', ['annule', 'resilie']) as $m) {
            $ajouter($m->activite_element_id, 'elements', $m->plafond());
        }

        $enveloppes = $this->enveloppes->situation($version);
        $activites = $this->suivi->activites($version)->keyBy(fn ($a) => $a['noeud']->ptba_element_id);
        $parParent = $noeuds->sortBy([['ordre', 'asc'], ['code', 'asc']])->groupBy(fn ($n) => $n->parent_element_id ?? 0);

        $branche = function (int $parent) use (&$branche, $parParent, $propres, $lignes, $tdrs, $marches, $suiviTdr, $suiviMarche, $enveloppes, $activites): array {
            return ($parParent->get($parent) ?? collect())->map(function ($n) use ($branche, $propres, $lignes, $tdrs, $marches, $suiviTdr, $suiviMarche, $enveloppes, $activites) {
                $enfants = $branche($n->ptba_element_id);
                $figures = $propres[$n->ptba_element_id] ?? $this->zero();
                foreach ($enfants as $e) {
                    $figures = $this->cumuler($figures, $e['figures']);
                }
                $a = $activites->get($n->ptba_element_id);

                return [
                    'noeud' => $n, 'type' => $n->element->type, 'libelle_niveau' => $n->element->type === 'composante' ? 'Composante' : 'Activité',
                    'figures' => $figures, 'enfants' => $enfants,
                    'enveloppe' => $enveloppes[$n->ptba_element_id] ?? null,
                    'lignes' => $lignes[$n->ptba_element_id] ?? [],
                    'resultats' => $a ? $a['indicateurs']->map(fn ($i) => ['libelle' => $i['indicateur']->libelle, 'unite' => $i['indicateur']->unite, 'cible' => $i['cible'], 'realise' => $i['realise'], 'taux' => $i['taux']])->all() : [],
                    'taux_resultats' => $a['taux'] ?? null,
                    'executions' => $tdrs->where('activite_element_id', $n->ptba_element_id)->map(fn ($t) => [
                        'nature' => 'TDR', 'icone' => 'file-earmark-richtext', 'reference' => $t->reference, 'titre' => $t->titre, 'base' => $t->montant,
                        'url' => route('tdrs.show', $t), 'annule' => ! $t->estActif(), 'detail' => $t->responsable?->name, 'suivi' => $suiviTdr[$t->id],
                    ])->concat($marches->where('activite_element_id', $n->ptba_element_id)->map(fn ($m) => [
                        'nature' => 'Marché', 'icone' => 'file-earmark-text', 'reference' => $m->reference, 'titre' => $m->objet, 'base' => $m->plafond(),
                        'url' => route('marches.show', $m), 'annule' => in_array($m->statut, ['annule', 'resilie'], true), 'detail' => $m->fournisseur->raison_sociale, 'suivi' => $suiviMarche[$m->id],
                    ]))->values()->all(),
                ];
            })->values()->all();
        };
        $racines = $branche(0);

        $total = $propres[0] ?? $this->zero();
        foreach ($racines as $r) {
            $total = $this->cumuler($total, $r['figures']);
        }

        return ['racines' => $racines, 'total' => $total, 'hors_arbre' => $propres[0] ?? $this->zero(), 'initial' => $initial];
    }

    private function zero(): array
    {
        return array_fill_keys(self::MESURES, '0.00');
    }

    private function cumuler(array $a, array $b): array
    {
        foreach (self::MESURES as $m) {
            $a[$m] = Argent::plus($a[$m], $b[$m]);
        }

        return $a;
    }
}
