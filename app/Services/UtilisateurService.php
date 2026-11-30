<?php

namespace App\Services;

use App\Models\AffectationRole;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\Journal;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\DB;

class UtilisateurService
{
    public function enregistrer(array $d, User $acteur, ?User $utilisateur = null): User
    {
        return DB::transaction(function () use ($d, $acteur, $utilisateur) {
            $org = Organisation::findOrFail(Tenant::exiger());
            $champs = collect($d)->only(['name', 'email', 'fonction', 'direction_id', 'service_id'])->all();
            $champs['actif'] = (bool) ($d['actif'] ?? false);
            if (filled($d['password'] ?? null)) {
                $champs['password'] = $d['password'];
            }
            if ($utilisateur) {
                RegleMetier::si(! $champs['actif'] && ($utilisateur->id === $acteur->id || $utilisateur->id === $org->admin_principal_id),
                    'Le compte de l\'administrateur principal (ou le vôtre) ne peut pas être désactivé.');
                $utilisateur->update($champs);
            } else {
                $utilisateur = new User($champs);
                $utilisateur->organisation_id = $org->id;
                $utilisateur->save();
            }

            // Un seul profil par utilisateur, valable pour toute l'organisation.
            $role = Role::findOrFail($d['role_id']);
            $avant = AffectationRole::where('user_id', $utilisateur->id)->get()->map(fn ($a) => $a->role?->libelle)->all();
            if ($utilisateur->id === $org->admin_principal_id) {
                RegleMetier::si(! in_array('utilisateurs.gerer', $role->permissions(), true), 'L\'administrateur principal doit garder le profil Administrateur.');
            }
            AffectationRole::where('user_id', $utilisateur->id)->get()->each->delete();
            AffectationRole::create(['user_id' => $utilisateur->id, 'role_id' => $role->id]);
            Journal::tracer('parametre_sensible', $utilisateur, ['profil' => $avant], ['profil' => $role->libelle]);
            $utilisateur->oublierDroits();

            return $utilisateur;
        });
    }
}
