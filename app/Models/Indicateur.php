<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Indicateur extends Modele
{
    use Auditable;

    protected $table = 'indicateurs';

    protected $casts = ['poids' => 'decimal:2'];

    public function element()
    {
        return $this->belongsTo(PtbaElement::class, 'ptba_element_id');
    }

    public function realisations()
    {
        return $this->hasMany(Realisation::class)->orderBy('date_effective');
    }
}
