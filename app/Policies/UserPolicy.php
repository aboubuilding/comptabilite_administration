<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Tenancy\Tenant;

/** Comptes d'une organisation : gérés dans l'organisation courante seulement. */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->peut('utilisateurs.gerer');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, User $compte): bool
    {
        // Un compte d'une autre organisation, ou de la plateforme, n'est jamais modifiable ici.
        return $this->viewAny($user) && ! $compte->est_super_admin && $compte->organisation_id !== null && $compte->organisation_id === Tenant::id();
    }
}
