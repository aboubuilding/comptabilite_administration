<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class CompteTresorerie extends Modele
{
    use Auditable;

    protected $table = 'comptes_tresorerie';

    public const TYPES = ['banque' => 'Compte bancaire', 'caisse' => 'Caisse'];

    protected $casts = ['actif' => 'boolean'];
}
