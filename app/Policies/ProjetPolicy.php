<?php

namespace App\Policies;

use App\Models\Projet;
use App\Models\User;

/** Projets PIP de l'organisation courante (la portée globale écarte déjà ceux des autres organisations). */
class ProjetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->peut('projets.consulter');
    }

    public function view(User $user, Projet $projet): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->peut('projets.gerer');
    }

    public function update(User $user, Projet $projet): bool
    {
        return $user->peut('projets.gerer') && $projet->enCours();
    }

    /** Clôturer ou rouvrir. */
    public function changerStatut(User $user, Projet $projet): bool
    {
        return $user->peut('projets.gerer');
    }
}
