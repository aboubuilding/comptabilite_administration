<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class LigneCout extends Modele
{
    use Auditable;

    protected $table = 'ligne_couts';

    protected $casts = ['cout_prevu' => 'decimal:2'];

    public function ligne()
    {
        return $this->belongsTo(LigneBudgetaire::class, 'ligne_budgetaire_id');
    }
}
