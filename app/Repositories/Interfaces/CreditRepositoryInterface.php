<?php

namespace App\Repositories\Interfaces;

use App\Models\PositionCredit;

/**
 * Sommes de la chaîne de la dépense, calculées depuis les événements (aucun total stocké).
 * Seul le décaissement consomme les crédits ; un décaissement en attente de validation les réserve.
 */
interface CreditRepositoryInterface
{
    public function position(int $ligneId, int $sourceId): PositionCredit;

    /** Crédit en vigueur du couple ligne × source. */
    public function creditEnVigueur(int $ligneId, int $sourceId): string;

    /** Décaissé (validé, ou en attente s'il augmente) sur ces positions : ce qui consomme les crédits. */
    public function consomme(array $positionIds, ?int $saufOperation = null): string;

    /** Décaissé (validé ou réservé) sur un marché ou un TDR. */
    public function consommeSur(string $colonne, int $id, ?int $saufOperation = null): string;

    /** Une dépense non soldée (montant net non nul dans une phase) s'appuie-t-elle sur ce marché ou ce TDR ? */
    public function dependances(string $colonne, int $id): bool;

    /**
     * Avancement des éléments d'exécution (TDR ou marchés) : montants validés par type de phase.
     *
     * @param  'tdr_id'|'marche_id'  $colonne
     * @return array<int, array{engage: string, mandate: string, paye: string}> par identifiant
     */
    public function avancement(string $colonne, array $ids): array;

    /**
     * Montants validés de chaque dépense par mesure, éventuellement limités à certaines sources.
     *
     * @return array<int, array{engage: string, mandate: string, paye: string}> par dépense
     */
    public function parOperation(array $ids, ?array $sourceIds = null): array;
}
