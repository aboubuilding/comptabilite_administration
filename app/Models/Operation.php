<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Support\Audit\Auditable;

/**
 * Dépense : rattachée à une ligne × source, elle suit les phases de la version de circuit figée à son lancement.
 * Ses montants sont ceux de ses événements ; seul le décaissement consomme les crédits.
 */
class Operation extends Modele implements Dossier
{
    use Auditable;

    protected $table = 'operations';

    protected $casts = ['inscrit_pip' => 'boolean'];

    public function beneficiaireEnregistre()
    {
        return $this->belongsTo(Beneficiaire::class, 'beneficiaire_id');
    }

    public function evenements()
    {
        return $this->hasMany(Evenement::class)->orderBy('ordre_phase')->orderBy('date_evenement')->orderBy('id');
    }

    public function circuitVersion()
    {
        return $this->belongsTo(CircuitVersion::class, 'circuit_version_id');
    }

    public function exercice()
    {
        return $this->belongsTo(Exercice::class, 'exercice_id');
    }

    public function ptba()
    {
        return $this->belongsTo(Ptba::class);
    }

    public function ligne()
    {
        return $this->belongsTo(LigneBudgetaire::class, 'ligne_budgetaire_id');
    }

    public function source()
    {
        return $this->belongsTo(SourceFinancement::class, 'source_id');
    }

    public function activite()
    {
        return $this->belongsTo(PtbaElement::class, 'activite_element_id');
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

    public function createur()
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    public function directionDossier(): ?int
    {
        return $this->direction_id;
    }

    public function libelleDossier(): string
    {
        return 'Dépense '.$this->reference;
    }

    public function urlDossier(): string
    {
        return route('depenses.show', $this->id);
    }
}
