<?php

namespace App\Models;

class Programmation extends Modele
{
    protected $table = 'programmations';

    protected $casts = ['quantite' => 'decimal:2'];
}
