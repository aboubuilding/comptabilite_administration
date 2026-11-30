<?php

namespace App\Models;

class PtbaElement extends Modele
{
    protected $table = 'ptba_elements';

    public function ptba()
    {
        return $this->belongsTo(Ptba::class);
    }

    public function indicateurs()
    {
        return $this->hasMany(Indicateur::class);
    }

    public function lignes()
    {
        return $this->hasMany(LigneBudgetaire::class);
    }

    public function versions()
    {
        return $this->hasMany(ElementVersion::class);
    }

    /** Contenu dans la version en vigueur, sinon dans la plus récente. */
    public function courant(): ?ElementVersion
    {
        return $this->versions()->orderByRaw('ptba_version_id = ? DESC', [$this->ptba->version_en_vigueur_id ?? 0])->orderByDesc('ptba_version_id')->first();
    }
}
