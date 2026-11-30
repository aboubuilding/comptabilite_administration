<?php

namespace App\Models;

use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class Facture extends Modele
{
    use Auditable, AvecPieces;

    protected $table = 'factures';

    protected $casts = ['montant' => 'decimal:2', 'date_facture' => 'date'];

    public function marche()
    {
        return $this->belongsTo(Marche::class);
    }

    public function mandatements()
    {
        return $this->hasMany(Mandatement::class);
    }
}
