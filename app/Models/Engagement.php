<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Enums\StatutOperation;
use App\Models\Concerns\AvecSaisie;
use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class Engagement extends Modele implements Dossier
{
    use Auditable, AvecSaisie, AvecPieces;

    protected $table = 'engagements';

    protected $casts = ['montant' => 'decimal:2', 'date_engagement' => 'date', 'statut' => StatutOperation::class, 'inscrit_pip' => 'boolean', 'soumis_le' => 'datetime', 'valide_le' => 'datetime', 'annule_le' => 'datetime'];

    public function ptba()
    {
        return $this->belongsTo(Ptba::class);
    }

    public function exercice()
    {
        return $this->belongsTo(Exercice::class, 'exercice_id');
    }

    public function ligne()
    {
        return $this->belongsTo(LigneBudgetaire::class, 'ligne_budgetaire_id');
    }

    public function position()
    {
        return $this->belongsTo(PositionCredit::class, 'position_credit_id');
    }

    public function source()
    {
        return $this->belongsTo(SourceFinancement::class, 'source_id');
    }

    public function activite()
    {
        return $this->belongsTo(PtbaElement::class, 'activite_element_id');
    }

    public function operationElement()
    {
        return $this->belongsTo(PtbaElement::class, 'operation_element_id');
    }

    public function direction()
    {
        return $this->belongsTo(Direction::class);
    }

    public function categorie()
    {
        return $this->belongsTo(CategorieDepense::class, 'categorie_depense_id');
    }

    public function rubriquePip()
    {
        return $this->belongsTo(RubriquePip::class, 'rubrique_pip_id');
    }

    public function fournisseur()
    {
        return $this->belongsTo(Fournisseur::class);
    }

    public function marche()
    {
        return $this->belongsTo(Marche::class);
    }

    public function tdr()
    {
        return $this->belongsTo(Tdr::class);
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function mandatements()
    {
        return $this->hasMany(Mandatement::class)->orderBy('id');
    }

    public function degagements()
    {
        return $this->hasMany(Degagement::class)->orderBy('id');
    }



    public function directionDossier(): ?int
    {
        return $this->direction_id;
    }

    public function libelleDossier(): string
    {
        return 'Engagement '.$this->reference;
    }

    public function urlDossier(): string
    {
        return route('engagements.show', $this->id);
    }
}
