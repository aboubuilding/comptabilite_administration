<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class SourceFinancement extends Modele
{
    use Auditable;

    protected $table = 'sources_financement';

    public const TYPES = ['etat' => 'État', 'bailleur' => 'Bailleur de fonds', 'ptf' => 'Partenaire technique et financier', 'autre' => 'Autre ressource autorisée'];

    protected $casts = ['actif' => 'boolean'];

    public function bailleur()
    {
        return $this->belongsTo(Bailleur::class);
    }
}
