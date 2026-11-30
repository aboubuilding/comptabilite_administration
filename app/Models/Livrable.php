<?php

namespace App\Models;

use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class Livrable extends Modele
{
    use Auditable, AvecPieces;

    protected $table = 'livrables';

    public const STATUTS = ['attendu' => 'Attendu', 'remis' => 'Remis'];

    protected $casts = ['date_prevue' => 'date', 'date_remise' => 'date'];

    public function marche()
    {
        return $this->belongsTo(Marche::class);
    }

    public function enRetard(): bool
    {
        return $this->statut === 'attendu' && $this->date_prevue !== null && $this->date_prevue->lt(today());
    }
}
