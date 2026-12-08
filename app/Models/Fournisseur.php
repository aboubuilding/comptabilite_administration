<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Fournisseur extends Modele
{
    use Auditable;

    protected $table = 'fournisseurs';

    public const TYPES = ['entreprise' => 'Entreprise', 'particulier' => 'Particulier', 'association' => 'Association ou ONG', 'administration' => 'Organisme public'];

    protected $casts = ['actif' => 'boolean', 'banque' => 'encrypted', 'compte_bancaire' => 'encrypted'];

    protected $hidden = ['banque', 'compte_bancaire'];

    public function marches()
    {
        return $this->hasMany(Marche::class);
    }

    public function operations()
    {
        return $this->hasMany(Operation::class)->orderBy('id');
    }
}
