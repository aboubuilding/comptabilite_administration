<?php

namespace App\Repositories\Interfaces;

use App\Models\PositionCredit;

/** Sommes de la chaîne de la dépense, calculées depuis les opérations (aucun total stocké). */
interface CreditRepositoryInterface
{
    public function position(int $ligneId, int $sourceId): PositionCredit;

    /** Crédit en vigueur du couple ligne × source. */
    public function creditEnVigueur(int $ligneId, int $sourceId): string;

    /** Engagements nets (dégagements déduits) qui consomment les crédits. */
    public function engageActif(array $positionIds, ?int $saufEngagement = null): string;

    public function engageActifMarche(int $marcheId, ?int $saufEngagement = null): string;

    public function engageActifTdr(int $tdrId, ?int $saufEngagement = null): string;

    /**
     * Avancement des éléments d'exécution (TDR ou marchés).
     *
     * @param  'tdr_id'|'marche_id'  $colonne
     * @return array<int, array{engage: string, mandate: string, paye: string}> par identifiant
     */
    public function avancement(string $colonne, array $ids): array;

    public function degage(int $engagementId, array $statuts = ['valide'], ?int $sauf = null): string;

    public function mandate(int $engagementId, ?int $sauf = null, ?array $statuts = null): string;

    public function paye(int $mandatId, ?int $sauf = null, ?array $statuts = null): string;

}
