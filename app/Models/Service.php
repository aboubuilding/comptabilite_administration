<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Service extends Modele
{
    use Auditable;

    protected $table = 'services';

    protected $casts = ['actif' => 'boolean'];

    public function direction()
    {
        return $this->belongsTo(Direction::class);
    }
}
