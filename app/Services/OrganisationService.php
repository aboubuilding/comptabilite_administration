<?php

namespace App\Services;

use App\Models\AffectationRole;
use App\Models\Devise;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Services\Circuits\CircuitsParDefaut;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Inscription, approbation par le Super Administrateur et initialisation d'une organisation. */
class OrganisationService
{
    /** Demande publique : l'organisation et son administrateur restent inactifs jusqu'à l'approbation. */
    public function inscrire(array $d): Organisation
    {
        return DB::transaction(function () use ($d) {
            $org = Organisation::create([
                'nom' => $d['nom'], 'sigle' => mb_strtoupper($d['sigle']), 'adresse' => $d['adresse'] ?? null,
                'telephone' => $d['telephone'] ?? null, 'email' => $d['email_organisation'] ?? null,
                'type_demande' => $d['type_demande'] ?? 'inscription', 'message_demande' => $d['message'] ?? null, 'statut' => 'en_attente',
            ]);
            $admin = new User(['name' => $d['admin_nom'], 'email' => $d['admin_email'], 'password' => $d['password'], 'actif' => false]);
            $admin->organisation_id = $org->id;
            $admin->save();
            $org->update(['admin_principal_id' => $admin->id]);

            return $org;
        });
    }

    public function approuver(Organisation $org, User $superAdmin): void
    {
        $this->exigerPlateforme($superAdmin);
        RegleMetier::si(! in_array($org->statut, ['en_attente', 'suspendue', 'refusee'], true), 'Cette organisation est déjà active.');
        DB::transaction(function () use ($org) {
            $premiere = $org->activee_le === null;
            $org->update(['statut' => 'active', 'activee_le' => $org->activee_le ?? now(), 'motif_decision' => null]);
            if ($premiere) {
                Tenant::pour($org->id, fn () => $this->initialiser($org));
            }
        });
    }

    public function refuserOuSuspendre(Organisation $org, string $statut, string $motif, User $superAdmin): void
    {
        $this->exigerPlateforme($superAdmin);
        RegleMetier::si(! in_array($statut, ['refusee', 'suspendue'], true), 'Décision inconnue.');
        RegleMetier::si(mb_strlen(trim($motif)) < 5, 'La décision doit être motivée.');
        $org->update(['statut' => $statut, 'motif_decision' => $motif]);
        Journal::tracer($statut === 'refusee' ? 'refus_organisation' : 'suspension_organisation', $org, null, null, $motif, $org->id);
    }

    private function exigerPlateforme(User $user): void
    {
        if (! $user->est_super_admin) {
            throw new AuthorizationException('Réservé au Super Administrateur.');
        }
    }

    /** Les trois profils et la source « État ». Le contexte d'organisation doit être défini. */
    public function initialiser(Organisation $org): void
    {
        foreach (config('droits.profils') as $code => [$libelle, $permissions]) {
            $role = Role::firstOrCreate(['code' => $code], ['libelle' => $libelle]);
            $this->definirPermissions($role, $permissions, false);
        }
        SourceFinancement::firstOrCreate(['code' => 'ETAT'], ['libelle' => 'Budget de l\'État', 'type' => 'etat']);
        CircuitsParDefaut::creer($org->id);
        foreach (Devise::PAR_DEFAUT as [$code, $libelle, $parite]) {
            Devise::firstOrCreate(['code' => $code], ['libelle' => $libelle, 'parite' => $parite, 'reference' => $code === Devise::REFERENCE]);
        }
        if ($org->admin_principal_id) {
            $admin = User::find($org->admin_principal_id);
            $admin->update(['actif' => true]);
            AffectationRole::firstOrCreate(['user_id' => $admin->id, 'role_id' => Role::where('code', 'administrateur')->value('id')]);
        }
    }

    public function definirPermissions(Role $role, array $permissions, bool $tracer = true): void
    {
        $permissions = array_values(array_intersect(array_unique($permissions), array_keys(Droits::catalogue())));
        $avant = $role->permissions();
        DB::table('role_permission')->where('role_id', $role->id)->delete();
        DB::table('role_permission')->insert(array_map(fn ($p) => ['role_id' => $role->id, 'permission' => $p], $permissions));
        if ($tracer) {
            Journal::tracer('parametre_sensible', $role, ['permissions' => $avant], ['permissions' => $permissions]);
        }
    }
}
