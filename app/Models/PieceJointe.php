<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class PieceJointe extends Modele
{
    use Auditable;

    protected $table = 'pieces_jointes';

    public function auteur()
    {
        return $this->belongsTo(User::class, 'ajoute_par');
    }
}
