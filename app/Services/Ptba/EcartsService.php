<?php

namespace App\Services\Ptba;

use App\Enums\TypeElement;
use App\Models\ElementVersion;
use App\Models\Ptba;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Support\Argent;
use Illuminate\Support\Collection;

/**
 * Avancement physique comparé à l'avancement financier (décaissé / coût prévu), par activité, composante et PTBA.
 * Au-dessus de l'activité, le physique est la moyenne pondérée par le coût et le financier est calculé sur les
 * montants cumulés (règle non négociable n° 7), sur les seules activités mesurables (qui ont une cible).
 */
class EcartsService
{
    /** Écart (en points de pourcentage) à partir duquel une alerte est levée. */
    public const SEUIL = '20';

    public const ALERTES = ['depense_en_avance' => 'Dépense en avance sur le physique', 'physique_en_avance' => 'Physique en avance sur la dépense'];

    public function __construct(private readonly SuiviPhysiqueService $suivi, private readonly SituationRepositoryInterface $situation) {}

    /**
     * @return array{lignes: list<array>, total: array}
     */
    public function construire(Ptba $ptba): array
    {
        $version = $ptba->versionEnVigueur;
        if (! $version) {
            return ['lignes' => [], 'total' => $this->mesure(collect())];
        }
        $noeuds = ElementVersion::with('element')->where('ptba_version_id', $version->id)->get();
        $parId = $noeuds->keyBy('ptba_element_id');
        $activiteDe = function (?int $elementId) use ($parId): ?int {
            for ($n = $parId->get($elementId); $n; $n = $parId->get($n->parent_element_id)) {
                if ($n->element->type === TypeElement::Activite->value) {
                    return $n->ptba_element_id;
                }
            }

            return null;
        };
        $paye = [];
        foreach ($this->situation->lignes(['ptba_id' => $ptba->id]) as $l) {
            if ($a = $activiteDe($l['element_id'])) {
                $paye[$a] = Argent::plus($paye[$a] ?? '0', $l['paye']);
            }
        }
        $activites = $this->suivi->activites($version)->mapWithKeys(fn ($a) => [$a['noeud']->ptba_element_id => $a + ['paye' => $paye[$a['noeud']->ptba_element_id] ?? '0.00']]);

        $lignes = [];
        $parcourir = function (?int $parent, int $niveau) use (&$parcourir, $noeuds, $activites, &$lignes) {
            foreach ($noeuds->where('parent_element_id', $parent)->sortBy([['ordre', 'asc'], ['code', 'asc']]) as $n) {
                if ($n->element->type === TypeElement::Activite->value) {
                    $a = $activites[$n->ptba_element_id];
                    $lignes[] = ['cout' => $a['cout'], 'paye' => $a['paye'], 'niveau' => $niveau, 'type' => 'activite', 'noeud' => $n] + $this->mesure(collect([$a]));

                    continue;
                }
                $position = count($lignes);
                $lignes[] = null;
                $parcourir($n->ptba_element_id, $niveau + 1);
                $descendants = $this->descendants($n->ptba_element_id, $noeuds, $activites);
                $lignes[$position] = ['niveau' => $niveau, 'type' => 'composante', 'noeud' => $n] + $this->mesure($descendants);
            }
        };
        $parcourir(null, 0);

        return ['lignes' => $lignes, 'total' => $this->mesure($activites->values())];
    }

    private function descendants(int $element, Collection $noeuds, Collection $activites): Collection
    {
        $trouvees = collect();
        foreach ($noeuds->where('parent_element_id', $element) as $enfant) {
            $a = $activites->get($enfant->ptba_element_id);
            $trouvees = $a ? $trouvees->push($a) : $trouvees->concat($this->descendants($enfant->ptba_element_id, $noeuds, $activites));
        }

        return $trouvees;
    }

    /** Physique, financier et écart d'un ensemble d'activités (seules les mesurables entrent dans la comparaison). */
    private function mesure(Collection $activites): array
    {
        $mesurables = $activites->filter(fn ($a) => $a['taux'] !== null);
        $cout = Argent::somme($mesurables->pluck('cout'));
        $paye = Argent::somme($mesurables->pluck('paye'));
        $physique = $this->suivi->tauxGlobal($activites);
        $financier = Argent::taux($paye, $cout);
        $ecart = $physique !== null && $financier !== null ? Argent::moins($financier, $physique) : null;
        $alerte = match (true) {
            $ecart === null => null,
            Argent::cmp($ecart, self::SEUIL) >= 0 => 'depense_en_avance',
            Argent::cmp($ecart, '-'.self::SEUIL) <= 0 => 'physique_en_avance',
            default => null,
        };

        return ['cout' => $cout, 'paye' => $paye, 'physique' => $physique, 'financier' => $financier, 'ecart' => $ecart, 'alerte' => $alerte,
            'mesurables' => $mesurables->count(), 'activites' => $activites->count()];
    }
}
