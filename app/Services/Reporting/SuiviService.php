<?php

namespace App\Services\Reporting;

use App\Models as M;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\IndicateursService;
use App\Support\Argent;
use Illuminate\Support\Collection;

/**
 * Suivi par activité et par source, consolidation PTBA → composante → activité et détail des montants.
 * Tout part des mêmes lignes de situation : un niveau est la somme exacte de ses lignes, les taux sont recalculés
 * sur les montants cumulés (règle non négociable n° 7).
 */
class SuiviService
{
    public const MESURES = [
        'credit' => 'Crédits', 'engage' => 'Engagé', 'mandate' => 'Ordonnancé', 'paye' => 'Décaissé',
        'disponible' => 'Disponible', 'attente' => 'En attente de validation',
    ];

    public function __construct(private readonly SituationService $situation, private readonly IndicateursService $indicateurs,
        private readonly SituationRepositoryInterface $repository) {}

    /**
     * Une ligne par activité, avec les totaux de chaque source et le total de l'activité.
     *
     * @return array{sources: Collection, lignes: list<array>, totaux: array, par_source: array}
     */
    public function croise(Collection $lignes): array
    {
        $sources = M\SourceFinancement::whereIn('id', $lignes->pluck('source_id')->unique())->orderBy('code')->get();
        $rows = $this->situation->parDimension($lignes, 'activite')->map(fn ($g) => [
            'libelle' => $g['libelle'], 'filtre' => $g['filtre'], 'totaux' => $g['totaux'],
            'par_source' => $sources->mapWithKeys(fn ($s) => [$s->id => $this->indicateurs->totaux($g['lignes']->where('source_id', $s->id))])->all(),
        ])->all();

        return [
            'sources' => $sources, 'lignes' => $rows, 'totaux' => $this->indicateurs->totaux($lignes),
            'par_source' => $sources->mapWithKeys(fn ($s) => [$s->id => $this->indicateurs->totaux($lignes->where('source_id', $s->id))])->all(),
        ];
    }

    /**
     * Arbre PTBA → composante → activité. Les lignes rattachées directement à un niveau qui a des sous-niveaux
     * forment une feuille « Rattaché directement » : la somme des enfants égale toujours le parent.
     *
     * @return list<array{cle: string, niveau: int, type: string, libelle: string, filtre: array, totaux: array, enfants: list<array>}>
     */
    public function arbre(Collection $lignes): array
    {
        $noeuds = $this->situation->noeuds($lignes);
        $ptbas = M\Ptba::get()->keyBy('id');
        $racines = [];

        foreach ($lignes->groupBy(fn ($l) => $l['ptba_id'] ?? 0) as $ptbaId => $deLaPtba) {
            $chemins = [];
            foreach ($deLaPtba as $l) {
                $chemin = [];
                for ($n = $noeuds->get($l['element_id']); $n; $n = $noeuds->get($n->parent_element_id)) {
                    array_unshift($chemin, $n);
                }
                $chemins[] = [$chemin, $l];
            }
            $ptba = $ptbas->get($ptbaId);
            $racines[] = $this->noeud('p'.$ptbaId, 0, $ptba ? 'ptba' : 'hors', $ptba ? $ptba->code.' — '.$ptba->intitule : 'Hors PTBA',
                $ptba ? ['ptba_id' => (int) $ptbaId] : ['rattachement' => 'hors_ptba'], $chemins, 0);
        }
        usort($racines, fn ($a, $b) => strcmp($a['libelle'], $b['libelle']));

        return $racines;
    }

    /** @param list<array{0: list<M\ElementVersion>, 1: array}> $chemins */
    private function noeud(string $cle, int $niveau, string $type, string $libelle, array $filtre, array $chemins, int $profondeur): array
    {
        $propres = [];
        $enfants = [];
        $parElement = [];
        foreach ($chemins as [$chemin, $ligne]) {
            if (count($chemin) <= $profondeur) {
                $propres[] = $ligne;
            } else {
                $parElement[$chemin[$profondeur]->ptba_element_id][] = [$chemin, $ligne];
            }
        }
        foreach ($parElement as $elementId => $sous) {
            $n = $sous[0][0][$profondeur];
            $enfants[] = $this->noeud($cle.'-'.$elementId, $niveau + 1, $n->element->type, $n->code.' — '.$n->libelle, ['element_id' => (int) $elementId], $sous, $profondeur + 1);
        }
        usort($enfants, fn ($a, $b) => strcmp($a['libelle'], $b['libelle']));
        if ($propres && $enfants) {
            $enfants[] = ['cle' => $cle.'-propre', 'niveau' => $niveau + 1, 'type' => 'propre', 'libelle' => 'Rattaché directement',
                'filtre' => [], 'totaux' => $this->indicateurs->totaux(collect($propres)), 'enfants' => []];
        }
        $toutes = collect($chemins)->pluck(1);

        return ['cle' => $cle, 'niveau' => $niveau, 'type' => $type, 'libelle' => $libelle, 'filtre' => $filtre,
            'totaux' => $this->indicateurs->totaux($toutes), 'enfants' => $enfants];
    }

    /** Arbre aplati dans l'ordre d'affichage (chaque ligne porte la clé de son parent). */
    public static function aplatir(array $noeuds, ?string $parent = null): array
    {
        $plat = [];
        foreach ($noeuds as $n) {
            $plat[] = ['parent' => $parent, 'a_enfants' => $n['enfants'] !== []] + array_diff_key($n, ['enfants' => 1]);
            array_push($plat, ...self::aplatir($n['enfants'], $n['cle']));
        }

        return $plat;
    }

    /**
     * Détail d'un montant : les événements (ou les crédits) qui le composent. Le total est celui de la situation
     * pour les mêmes filtres. Pour « disponible », crédits et décaissements sont fournis avec la différence.
     */
    public function detail(string $mesure, array $filtres, int $parPage = 25): array
    {
        if ($mesure === 'credit') {
            $credits = $this->repository->detailCredits($filtres, $parPage);

            return ['mesure' => $mesure, 'credits' => $credits, 'total' => $credits['total']];
        }
        if ($mesure === 'disponible') {
            $credits = $this->repository->detailCredits($filtres, $parPage);
            $paye = $this->repository->detailEvenements('paye', $filtres, $parPage);

            return ['mesure' => $mesure, 'credits' => $credits, 'evenements' => $paye, 'total' => Argent::moins($credits['total'], $paye['total'])];
        }
        $evenements = $this->repository->detailEvenements($mesure, $filtres, $parPage);

        return ['mesure' => $mesure, 'evenements' => $evenements, 'total' => $evenements['total']];
    }
}
