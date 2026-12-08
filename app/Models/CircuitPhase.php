<?php

namespace App\Models;

use App\Support\Audit\Auditable;

/** Phase d'une version de circuit : type, validation facultative (décochée par défaut), pièces attendues. */
class CircuitPhase extends Modele
{
    use Auditable;

    public const TYPES = ['engagement' => 'Engagement', 'ordonnancement' => 'Ordonnancement', 'decaissement' => 'Décaissement', 'autre' => 'Autre (visa, contrôle…)'];

    /** Types présents au plus une fois par version ; « Décaissement » exactement une fois, en dernier. */
    public const UNIQUES = ['engagement', 'ordonnancement', 'decaissement'];

    protected $table = 'circuit_phases';

    protected $casts = ['validation_requise' => 'boolean', 'pieces_requises' => 'array'];

    public function version()
    {
        return $this->belongsTo(CircuitVersion::class, 'circuit_version_id');
    }
}
