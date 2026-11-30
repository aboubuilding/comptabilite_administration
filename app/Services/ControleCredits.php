<?php

namespace App\Services;

use App\Models\Credit;
use App\Models\ElementVersion;
use App\Models\LigneBudgetaire;
use App\Models\PositionCredit;
use App\Models\SourceFinancement;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;
use App\Support\RegleMetier;

/**
 * Contrôle des crédits à tous les niveaux. L'unité élémentaire est le couple ligne × source ;
 * chaque niveau supérieur (opération, activité, composante, …, PTBA) est la somme des lignes qu'il porte.
 */
class ControleCredits
{
    public function __construct(private readonly CreditRepositoryInterface $credits) {}

    public function disponible(int $ligneId, int $sourceId, ?int $saufEngagement = null): string
    {
        $position = $this->credits->position($ligneId, $sourceId);

        return Argent::moins($this->credits->creditEnVigueur($ligneId, $sourceId), $this->credits->engageActif([$position->id], $saufEngagement));
    }

    /**
     * Portées à contrôler, de la plus fine à la plus large.
     *
     * @return list<array{libelle: string, lignes: list<int>}>
     */
    private function niveaux(LigneBudgetaire $ligne, ?int $versionId): array
    {
        $niveaux = [['libelle' => 'ligne '.$ligne->code, 'lignes' => [$ligne->id]]];
        if (! $ligne->ptba_id || ! $versionId) {
            return $niveaux;
        }
        $noeuds = ElementVersion::where('ptba_version_id', $versionId)->get()->keyBy('ptba_element_id');
        $lignes = LigneBudgetaire::where('ptba_id', $ligne->ptba_id)->get(['id', 'ptba_element_id']);
        for ($n = $ligne->ptba_element_id ? $noeuds->get($ligne->ptba_element_id) : null; $n; $n = $noeuds->get($n->parent_element_id)) {
            $descendants = [$n->ptba_element_id];
            for ($i = 0; $i < count($descendants); $i++) {
                array_push($descendants, ...$noeuds->where('parent_element_id', $descendants[$i])->pluck('ptba_element_id')->all());
            }
            $niveaux[] = ['libelle' => $n->code.' — '.$n->libelle, 'lignes' => $lignes->whereIn('ptba_element_id', $descendants)->pluck('id')->values()->all()];
        }
        $niveaux[] = ['libelle' => 'PTBA', 'lignes' => $lignes->pluck('id')->all()];

        return $niveaux;
    }

    public function exigerDisponible(LigneBudgetaire $ligne, int $sourceId, string $montant, ?int $saufEngagement = null): void
    {
        $version = $ligne->ptba_id ? $ligne->ptba()->first()->version_en_vigueur_id : null;
        $source = SourceFinancement::findOrFail($sourceId);

        foreach ($this->niveaux($ligne, $version) as $niveau) {
            $credit = Argent::somme(Credit::whereIn('ligne_budgetaire_id', $niveau['lignes'])->where('source_id', $sourceId)
                ->when($ligne->ptba_id, fn ($q) => $q->where('ptba_version_id', $version ?? 0), fn ($q) => $q->whereNull('ptba_version_id'))
                ->pluck('montant'));
            $positions = PositionCredit::whereIn('ligne_budgetaire_id', $niveau['lignes'])->where('source_id', $sourceId)->pluck('id')->all();
            $disponible = Argent::moins($credit, $this->credits->engageActif($positions, $saufEngagement));
            RegleMetier::si(Argent::superieur($montant, $disponible),
                'Crédits insuffisants au niveau « '.$niveau['libelle'].' » pour la source '.$source->code.' : disponible '
                .Argent::format($disponible).', demandé '.Argent::format($montant).'.');
        }
    }
}
