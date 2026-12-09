<?php

namespace App\Repositories\Interfaces;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Situation par couple ligne × source : base unique de tous les tableaux, états et exports. */
interface SituationRepositoryInterface
{
    /**
     * @param  array{exercice_id?: ?int, direction_id?: ?int, directions?: ?array, ptba_id?: ?int, source_id?: ?int, bailleur_id?: ?int,
     *               rattachement?: ?string, element_id?: ?int, pip?: ?string, date_du?: ?string, date_au?: ?string}  $filtres
     * @return Collection<int, array<string, mixed>>
     */
    public function lignes(array $filtres = []): Collection;

    /**
     * Événements qui composent un montant (engage, mandate, paye : validés ; attente : décaissements à valider), paginés.
     * Le total porte sur toute la liste et est égal au montant de la situation.
     *
     * @return array{total: string, page: LengthAwarePaginator}
     */
    public function detailEvenements(string $mesure, array $filtres, int $parPage = 25): array;

    /**
     * Crédits en vigueur qui composent le montant des crédits, paginés.
     *
     * @return array{total: string, page: LengthAwarePaginator}
     */
    public function detailCredits(array $filtres, int $parPage = 25): array;

    /** Montants par mois : engagé validé, mandaté validé, décaissé confirmé. */
    public function mensuel(array $filtres = []): array;

    /**
     * Décaissé confirmé par activité (élément de la ligne) et par mois.
     *
     * @return array<int, array<int, string>> [élément][mois] => montant
     */
    public function payeParElementEtMois(array $filtres = []): array;
}
