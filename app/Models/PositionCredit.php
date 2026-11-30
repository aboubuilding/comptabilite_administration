<?php

namespace App\Models;

class PositionCredit extends Modele
{
    protected $table = 'positions_credit';

    public function ligne()
    {
        return $this->belongsTo(LigneBudgetaire::class, 'ligne_budgetaire_id');
    }

    public function source()
    {
        return $this->belongsTo(SourceFinancement::class, 'source_id');
    }
}
