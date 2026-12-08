<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

class Organisation extends Model
{
    use Auditable;

    /** Organisations où l'administrateur général peut entrer et agir. */
    public const STATUTS_ACCESSIBLES = ['active', 'suspendue'];

    public const STATUTS = ['en_attente' => 'En attente d\'approbation', 'active' => 'Active', 'suspendue' => 'Suspendue', 'refusee' => 'Refusée'];

    public const MODES_PASSATION = ['Appel d\'offres ouvert', 'Appel d\'offres restreint', 'Demande de cotation', 'Entente directe', 'Achat sur facture'];

    protected $guarded = ['id'];

    protected $casts = ['parametres' => 'array', 'activee_le' => 'datetime', 'afficher_publiquement' => 'boolean'];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function adminPrincipal()
    {
        return $this->belongsTo(User::class, 'admin_principal_id');
    }

    public function modesPassation(): array
    {
        return $this->parametres['modes_passation'] ?? self::MODES_PASSATION;
    }
}
