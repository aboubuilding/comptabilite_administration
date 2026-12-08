<?php

namespace App\Policies;

use App\Models\Circuit;
use App\Models\User;

/** Circuits de l'organisation courante (la portée globale écarte déjà ceux des autres organisations). */
class CircuitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->peut('circuits.consulter');
    }

    public function view(User $user, Circuit $circuit): bool
    {
        return $this->viewAny($user);
    }

    /** Créer un circuit, modifier ses versions brouillon et ses phases, publier, activer. */
    public function gerer(User $user, ?Circuit $circuit = null): bool
    {
        return $user->peut('circuits.gerer');
    }
}
