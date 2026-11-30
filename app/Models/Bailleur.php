<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Bailleur extends Modele
{
    use Auditable;

    protected $table = 'bailleurs';

    public const TYPES = ['bailleur' => 'Bailleur de fonds', 'ptf' => 'Partenaire technique et financier', 'autre' => 'Autre partenaire'];

    protected $casts = ['actif' => 'boolean'];

    public function sources()
    {
        return $this->hasMany(SourceFinancement::class);
    }
}
