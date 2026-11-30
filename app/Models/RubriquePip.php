<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class RubriquePip extends Modele
{
    use Auditable;

    protected $table = 'rubriques_pip';

    protected $casts = ['actif' => 'boolean'];
}
