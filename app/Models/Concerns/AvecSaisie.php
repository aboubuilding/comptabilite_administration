<?php

namespace App\Models\Concerns;

use App\Models\User;

trait AvecSaisie
{
    public function saisisseur()
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }
}
