<?php

namespace App\Models;

use App\Support\Audit\Auditable;

/** Circuit de la dépense : suite ordonnée de phases, versionnée. Un seul circuit actif par portée. */
class Circuit extends Modele
{
    use Auditable;

    public const PORTEES = ['ptba' => 'Dépenses du PTBA', 'hors_pip' => 'Dépenses hors PIP'];

    protected $table = 'circuits';

    protected $casts = ['actif' => 'boolean'];

    public function versions()
    {
        return $this->hasMany(CircuitVersion::class)->orderByDesc('numero');
    }

    public function versionPubliee(): ?CircuitVersion
    {
        return $this->versions()->where('statut', 'publiee')->first();
    }

    public function brouillon(): ?CircuitVersion
    {
        return $this->versions()->where('statut', 'brouillon')->first();
    }
}
