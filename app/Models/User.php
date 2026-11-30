<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

/**
 * L'authentification doit trouver un compte sans contexte d'organisation : pas de portée globale ici.
 * Toute lecture d'utilisateurs passe par la portée « deLOrganisation ».
 */
class User extends Authenticatable
{
    use Auditable, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'fonction', 'direction_id', 'service_id', 'actif'];

    protected $hidden = ['password', 'remember_token', 'totp_secret'];

    private ?array $droits = null;

    private ?int $droitsOrganisation = null;

    protected function casts(): array
    {
        return ['password' => 'hashed', 'actif' => 'boolean', 'est_super_admin' => 'boolean', 'totp_secret' => 'encrypted', 'totp_active_le' => 'datetime', 'derniere_connexion_le' => 'datetime'];
    }

    public function organisation()
    {
        return $this->belongsTo(Organisation::class);
    }

    public function direction()
    {
        return $this->belongsTo(Direction::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function affectations()
    {
        return $this->hasMany(AffectationRole::class);
    }

    public function scopeDeLOrganisation($q)
    {
        return Tenant::id() === null ? $q->whereRaw('1 = 0') : $q->where('users.organisation_id', Tenant::id());
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return static::query()->deLOrganisation()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    /** @return array<string, list<array{direction: ?int, service: ?int}>> permission → portées accordées */
    public function droits(): array
    {
        if ($this->droits === null || $this->droitsOrganisation !== Tenant::id()) {
            $this->droitsOrganisation = Tenant::id();
            $this->droits = [];
            $lignes = DB::table('affectations_roles as a')
                ->join('role_permission as p', 'p.role_id', '=', 'a.role_id')
                ->leftJoin('services as s', 's.id', '=', 'a.service_id')
                ->where('a.user_id', $this->id)->where('a.organisation_id', Tenant::id() ?? 0)
                ->get(['p.permission', 'a.direction_id', 'a.service_id', 's.direction_id as direction_du_service']);
            foreach ($lignes as $l) {
                // Une portée limitée à un service s'applique à la direction de ce service ; sans direction, elle ne couvre rien.
                $direction = $l->direction_id ?? ($l->service_id ? ($l->direction_du_service ?? 0) : null);
                $this->droits[$l->permission][] = $direction === null ? null : (int) $direction;
            }
        }

        return $this->droits;
    }

    public function oublierDroits(): void
    {
        $this->droits = null;
    }

    /**
     * Permission, éventuellement limitée à une direction. Sans direction demandée, toute portée convient
     * (affichage d'un menu) ; avec une direction, l'affectation doit la couvrir.
     */
    public function peut(string $permission, ?int $directionId = null): bool
    {
        if (! $this->actif) {
            return false;
        }
        // Assistance accordée par l'organisation : consultation seule (D7).
        if ($this->est_super_admin) {
            return Tenant::lectureSeule() && str_ends_with($permission, '.consulter');
        }
        if ($this->organisation_id !== Tenant::id()) {
            return false;
        }
        foreach ($this->droits()[$permission] ?? [] as $portee) {
            if ($directionId === null || $portee === null || $portee === $directionId) {
                return true;
            }
        }

        return false;
    }

    /** Directions couvertes par la permission ; null = toute l'organisation. */
    public function directionsPour(string $permission): ?array
    {
        if ($this->est_super_admin) {
            return null;
        }
        $portees = $this->droits()[$permission] ?? [];

        return in_array(null, $portees, true) ? null : array_values(array_unique($portees));
    }
}
