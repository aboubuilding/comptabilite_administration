<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Contrôle des droits dans les services : seconde barrière après les middlewares. */
final class Droits
{
    public static function exiger(User $user, string $permission, ?int $directionId = null): void
    {
        if (! $user->peut($permission, $directionId)) {
            throw new AuthorizationException('Vous n\'avez pas le droit d\'effectuer cette action'.($directionId ? ' pour cette direction' : '').'.');
        }
    }

    public static function catalogue(): array
    {
        return array_merge(...array_values(config('droits.permissions')));
    }
}
