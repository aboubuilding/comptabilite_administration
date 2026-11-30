<?php

namespace App\Models;

use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class Realisation extends Modele
{
    use Auditable, AvecPieces;

    protected $table = 'realisations';

    protected $casts = ['quantite' => 'decimal:2', 'date_effective' => 'date', 'annule_le' => 'datetime'];

    public function indicateur()
    {
        return $this->belongsTo(Indicateur::class);
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }
}
