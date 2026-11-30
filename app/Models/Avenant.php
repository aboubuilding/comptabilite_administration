<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Avenant extends Modele
{
    use Auditable;

    protected $table = 'avenants';

    protected $casts = ['montant' => 'decimal:2', 'date_avenant' => 'date'];
}
