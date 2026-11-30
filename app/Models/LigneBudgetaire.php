<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Models\Concerns\AvecSaisie;
use App\Support\Argent;
use App\Support\Audit\Auditable;

class LigneBudgetaire extends Modele implements Dossier
{
    use Auditable, AvecSaisie;

    protected $table = 'lignes_budgetaires';

    public const STATUTS_HORS = ['validee' => 'Active', 'brouillon' => 'Sans crédits', 'soumise' => 'Sans crédits'];

    protected $casts = ['credits_proposes' => 'array'];

    public function exercice()
    {
        return $this->belongsTo(Exercice::class, 'exercice_id');
    }

    public function ptba()
    {
        return $this->belongsTo(Ptba::class);
    }

    public function element()
    {
        return $this->belongsTo(PtbaElement::class, 'ptba_element_id');
    }

    public function categorie()
    {
        return $this->belongsTo(CategorieDepense::class, 'categorie_depense_id');
    }

    public function direction()
    {
        return $this->belongsTo(Direction::class);
    }

    public function positions()
    {
        return $this->hasMany(PositionCredit::class);
    }

    /** Crédits en vigueur d'une ligne hors PTBA. */
    public function creditsHors()
    {
        return $this->hasMany(Credit::class)->whereNull('ptba_version_id');
    }



    public function directionDossier(): ?int
    {
        return $this->direction_id;
    }


    public function libelleDossier(): string
    {
        return 'Crédits hors PTBA '.$this->code.' — '.$this->libelle;
    }

    public function urlDossier(): string
    {
        return route('lignes-hors.show', $this->id);
    }
}
