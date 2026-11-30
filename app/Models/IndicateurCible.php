<?php

namespace App\Models;

class IndicateurCible extends Modele
{
    protected $table = 'indicateur_cibles';

    protected $casts = ['cible' => 'decimal:2', 'valeur_reference' => 'decimal:2'];

    public function indicateur()
    {
        return $this->belongsTo(Indicateur::class);
    }
}
