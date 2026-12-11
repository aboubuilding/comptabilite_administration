<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Evenement;
use App\Support\Droits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Filtres communs des listes d'opérations et cloisonnement par direction. */
trait ListeOperations
{
    /** Filtre les engagements (directement ou à travers une relation) selon la portée et les filtres. */
    protected function filtrerEngagements(Builder $q, Request $request, string $permission, ?int $exerciceId): Builder
    {
        $directions = $request->user()->directionsPour($permission);

        return $q->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))
            ->when($exerciceId, fn ($q, $v) => $q->where('exercice_id', $v))
            ->when($request->query('direction_id'), fn ($q, $v) => $q->where('direction_id', $v))
            ->when($request->query('ptba_id'), fn ($q, $v) => $q->where('ptba_id', $v))
            ->when($request->query('source_id'), fn ($q, $v) => $q->whereIn('id', Evenement::where('source_id', $v)->select('operation_id')))
            ->when(in_array($request->query('rattachement'), ['ptba', 'hors_ptba'], true), fn ($q) => $q->where('rattachement', $request->query('rattachement')))
            ->when(in_array($request->query('pip'), ['oui', 'non'], true), fn ($q) => $q->where('inscrit_pip', $request->query('pip') === 'oui'));
    }

    protected function exigerLecture(Request $request, Model $operation, string $permission): void
    {
        Droits::exiger($request->user(), $permission, $operation->directionDossier());
    }
}
