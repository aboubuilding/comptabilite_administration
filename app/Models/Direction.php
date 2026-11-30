<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Direction extends Modele
{
    use Auditable;

    protected $table = 'directions';

    protected $casts = ['actif' => 'boolean'];

    public function services()
    {
        return $this->hasMany(Service::class);
    }
}
