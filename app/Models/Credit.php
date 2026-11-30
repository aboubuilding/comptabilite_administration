<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Credit extends Modele
{
    use Auditable;

    protected $table = 'credits';

    protected $casts = ['montant' => 'decimal:2'];

    public function ligne()
    {
        return $this->belongsTo(LigneBudgetaire::class, 'ligne_budgetaire_id');
    }

    public function source()
    {
        return $this->belongsTo(SourceFinancement::class, 'source_id');
    }
}
