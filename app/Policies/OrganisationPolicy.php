<?php

namespace App\Policies;

use App\Models\Organisation;
use App\Models\User;
use App\Support\Tenancy\Tenant;

/** Organisations : l'administrateur général les gère toutes ; une organisation gère sa propre fiche. */
class OrganisationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->actif && $user->est_super_admin;
    }

    public function view(User $user, Organisation $organisation): bool
    {
        return $this->viewAny($user);
    }

    /** Approuver, suspendre, refuser une organisation. */
    public function decider(User $user, Organisation $organisation): bool
    {
        return $this->viewAny($user);
    }

    /** Entrer dans une organisation pour y agir (lecture et écriture, journalisées). */
    public function entrer(User $user, Organisation $organisation): bool
    {
        return $this->viewAny($user) && in_array($organisation->statut, Organisation::STATUTS_ACCESSIBLES, true);
    }

    /** Modifier la fiche et les paramètres : seulement l'organisation courante. */
    public function update(User $user, Organisation $organisation): bool
    {
        return $organisation->id === Tenant::id() && $user->peut('organisation.gerer');
    }
}
