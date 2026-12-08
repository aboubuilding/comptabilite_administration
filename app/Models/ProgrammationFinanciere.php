<?php

namespace App\Models;

use App\Support\Audit\Auditable;

/** Montant qu'on prévoit de décaisser sur une activité un mois donné : indicatif, comparé aux décaissements. */
class ProgrammationFinanciere extends Modele
{
    use Auditable;

    protected $table = 'programmations_financieres';

    protected $casts = ['montant' => 'decimal:2'];
}
