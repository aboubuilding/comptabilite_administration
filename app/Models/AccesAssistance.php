<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class AccesAssistance extends Modele
{
    use Auditable;

    protected $table = 'acces_assistance';

    protected $casts = ['expire_le' => 'datetime', 'revoque_le' => 'datetime'];

    public function accordePar()
    {
        return $this->belongsTo(User::class, 'accorde_par');
    }

    public function actif(): bool
    {
        return $this->revoque_le === null && $this->expire_le->isFuture();
    }
}
