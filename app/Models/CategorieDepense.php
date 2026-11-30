<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class CategorieDepense extends Modele
{
    use Auditable;

    protected $table = 'categories_depenses';

    protected $casts = ['actif' => 'boolean'];
}
