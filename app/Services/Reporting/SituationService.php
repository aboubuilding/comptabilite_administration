<?php

namespace App\Services\Reporting;

use App\Models as M;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\IndicateursService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/** Filtres cohérents et regroupements par dimension, tous issus des mêmes lignes de situation. */
class SituationService
{
    public const DIMENSIONS = [
        'direction' => 'Direction', 'ptba' => 'PTBA', 'composante' => 'Composante', 'activite' => 'Activité',
        'source' => 'Source de financement', 'bailleur' => 'Bailleur', 'exercice' => 'Exercice', 'ligne' => 'Ligne budgétaire',
    ];

    public function __construct(private readonly SituationRepositoryInterface $repository, private readonly IndicateursService $indicateurs) {}

    /** Filtres lus dans la requête, bornés à la portée de l'utilisateur. */
    public function filtres(Request $request, ?int $exerciceParDefaut): array
    {
        $f = [];
        foreach (['direction_id', 'ptba_id', 'source_id', 'bailleur_id', 'element_id', 'ligne_id'] as $c) {
            $f[$c] = (int) $request->query($c) ?: null;
        }
        $e = $request->query('exercice_id');
        $f['exercice_id'] = $e === 'tous' ? null : ((int) $e ?: $exerciceParDefaut);
        $f['mesure'] = in_array($request->query('mesure'), ['credit', 'engage', 'mandate', 'paye', 'disponible', 'attente'], true) ? $request->query('mesure') : null;
        $f['rattachement'] = in_array($request->query('rattachement'), ['ptba', 'hors_ptba'], true) ? $request->query('rattachement') : null;
        $f['pip'] = in_array($request->query('pip'), ['oui', 'non'], true) ? $request->query('pip') : null;
        foreach (['date_du', 'date_au'] as $c) {
            $f[$c] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($c)) ? $request->query($c) : null;
        }
        if (($directions = $request->user()->directionsPour('reporting.consulter')) !== null) {
            $f['directions'] = $directions;
        }

        return $f;
    }

    /** Paramètres d'URL reproduisant les filtres (liens vers le détail). */
    public static function url(array $filtres, array $extra = []): array
    {
        $p = array_filter(array_merge(Arr::except($filtres, ['directions']), $extra), fn ($v) => $v !== null);
        if (($filtres['exercice_id'] ?? null) === null) {
            $p['exercice_id'] = $extra['exercice_id'] ?? 'tous';
        }

        return $p;
    }

    public function lignes(array $filtres): Collection
    {
        return $this->repository->lignes($filtres);
    }

    public function mensuel(array $filtres): array
    {
        return $this->repository->mensuel($filtres);
    }

    public function totaux(Collection $lignes): array
    {
        return $this->indicateurs->totaux($lignes);
    }

    /**
     * Regroupement par dimension. Les lignes sans valeur pour la dimension forment un groupe « Non rattaché » :
     * la somme des groupes reste égale au total.
     *
     * @return Collection<int, array{libelle: string, filtre: array, totaux: array}>
     */
    public function parDimension(Collection $lignes, string $dimension): Collection
    {
        $libelles = $this->libelles($lignes, $dimension);

        return $lignes->groupBy(fn ($l) => (string) ($libelles['cle']($l) ?? 0))
            ->map(function (Collection $g, $cle) use ($libelles, $dimension) {
                $filtre = match ($dimension) {
                    'direction' => ['direction_id' => (int) $cle ?: null], 'ptba' => ['ptba_id' => (int) $cle ?: null],
                    'composante', 'activite' => ['element_id' => (int) $cle ?: null],
                    'source' => ['source_id' => (int) $cle ?: null], 'bailleur' => ['bailleur_id' => (int) $cle ?: null],
                    'exercice' => ['exercice_id' => (int) $cle ?: null], 'ligne' => ['ligne_id' => (int) $cle ?: null], default => [],
                };
                $libelle = $libelles['noms'][(int) $cle] ?? ($dimension === 'bailleur' ? 'État et ressources sans bailleur' : ($dimension === 'ptba' ? 'Hors PTBA' : 'Non rattaché'));

                return ['libelle' => $libelle, 'filtre' => array_filter($filtre), 'totaux' => $this->indicateurs->totaux($g), 'lignes' => $g];
            })->sortBy('libelle')->values();
    }

    /** Noeuds de la version en vigueur des PTBA des lignes, par élément (pour remonter de l'activité au PTBA). */
    public function noeuds(Collection $lignes): Collection
    {
        $versions = M\Ptba::whereIn('id', $lignes->pluck('ptba_id')->filter()->unique())->pluck('version_en_vigueur_id')->filter();

        return M\ElementVersion::with('element')->whereIn('ptba_version_id', $versions)->get()->keyBy('ptba_element_id');
    }

    private function libelles(Collection $lignes, string $dimension): array
    {
        $simple = fn (string $colonne, array $noms) => ['cle' => fn ($l) => $l[$colonne], 'noms' => $noms];

        return match ($dimension) {
            'direction' => $simple('direction_id', M\Direction::pluck('libelle', 'id')->all()),
            'ptba' => $simple('ptba_id', M\Ptba::get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->intitule])->all()),
            'source' => $simple('source_id', M\SourceFinancement::get()->mapWithKeys(fn ($s) => [$s->id => $s->code.' — '.$s->libelle])->all()),
            'exercice' => $simple('exercice_id', M\Exercice::pluck('annee', 'id')->map(fn ($a) => (string) $a)->all()),
            'ligne' => $simple('ligne_id', $lignes->mapWithKeys(fn ($l) => [$l['ligne_id'] => $l['ligne_code'].' — '.$l['ligne_libelle']])->all()),
            'bailleur' => [
                'cle' => fn ($l) => ($s ??= M\SourceFinancement::pluck('bailleur_id', 'id'))[$l['source_id']] ?? null,
                'noms' => M\Bailleur::pluck('nom', 'id')->all(),
            ],
            default => $this->ancetres($lignes, $dimension),
        };
    }

    private function ancetres(Collection $lignes, string $type): array
    {
        $versions = M\Ptba::whereIn('id', $lignes->pluck('ptba_id')->filter()->unique())->pluck('version_en_vigueur_id')->filter();
        $noeuds = M\ElementVersion::with('element')->whereIn('ptba_version_id', $versions)->get()->keyBy('ptba_element_id');
        $codes = M\Ptba::pluck('code', 'id');
        $noms = [];
        $cle = function ($l) use ($noeuds, $type, &$noms, $codes) {
            for ($n = $noeuds->get($l['element_id']); $n; $n = $noeuds->get($n->parent_element_id)) {
                if ($n->element->type === $type) {
                    $noms[$n->ptba_element_id] = ($codes[$n->element->ptba_id] ?? '').' · '.$n->code.' — '.$n->libelle;

                    return $n->ptba_element_id;
                }
            }

            return null;
        };
        foreach ($lignes as $l) {
            $cle($l);
        }

        return ['cle' => $cle, 'noms' => $noms];
    }
}
