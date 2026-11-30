<?php

namespace App\Repositories\Interfaces;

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

    /** Montants par mois : engagé validé, mandaté validé, décaissé confirmé. */
    public function mensuel(array $filtres = []): array;
}
