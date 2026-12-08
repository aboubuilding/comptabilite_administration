<?php

namespace App\Policies;

use App\Models\User;

/** Journal d'audit : celui de son organisation avec « audit.consulter » ; celui de toute la plateforme pour l'administrateur général. */
class JournalAuditPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->peut('audit.consulter');
    }

    public function viewAll(User $user): bool
    {
        return $user->actif && $user->est_super_admin;
    }
}
