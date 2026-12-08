<?php

namespace App\Models;

use App\Support\Audit\Auditable;

/** Version d'un circuit. Brouillon modifiable ; publiée, elle ne change plus ; retirée quand une suivante est publiée. */
class CircuitVersion extends Modele
{
    use Auditable;

    public const STATUTS = ['brouillon' => 'Brouillon', 'publiee' => 'Publiée', 'retiree' => 'Retirée'];

    protected $table = 'circuit_versions';

    protected $casts = ['publiee_le' => 'datetime', 'retiree_le' => 'datetime'];

    public function circuit()
    {
        return $this->belongsTo(Circuit::class);
    }

    public function phases()
    {
        return $this->hasMany(CircuitPhase::class)->orderBy('ordre');
    }

    public function publiePar()
    {
        return $this->belongsTo(User::class, 'publiee_par');
    }

    public function modifiable(): bool
    {
        return $this->statut === 'brouillon';
    }
}
