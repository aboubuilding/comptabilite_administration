<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Import extends Modele
{
    use Auditable;

    protected $table = 'imports';

    protected $casts = ['entetes' => 'array', 'correspondance' => 'array', 'controles' => 'array', 'rapport' => 'array', 'importe_le' => 'datetime'];

    public function ptba()
    {
        return $this->belongsTo(Ptba::class);
    }

    public function lignes()
    {
        return $this->hasMany(ImportLigne::class)->orderBy('numero');
    }
}
