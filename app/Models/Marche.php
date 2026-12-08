<?php

namespace App\Models;

use App\Models\Concerns\AvecPieces;
use App\Support\Argent;
use App\Support\Audit\Auditable;

class Marche extends Modele
{
    use Auditable, AvecPieces;

    protected $table = 'marches';

    public const TYPES = ['marche' => 'Marché', 'contrat' => 'Contrat', 'bon_commande' => 'Bon de commande'];

    public const STATUTS = ['preparation' => 'En préparation', 'attribue' => 'Attribué', 'execution' => 'En exécution', 'solde' => 'Soldé', 'resilie' => 'Résilié', 'annule' => 'Annulé'];

    public const TRANSITIONS = ['preparation' => ['attribue', 'annule'], 'attribue' => ['execution', 'resilie', 'annule'], 'execution' => ['solde', 'resilie'], 'solde' => [], 'resilie' => [], 'annule' => []];

    protected $casts = ['montant' => 'decimal:2', 'date_signature' => 'date', 'date_debut' => 'date', 'date_fin' => 'date'];

    public function fournisseur()
    {
        return $this->belongsTo(Fournisseur::class);
    }

    public function exercice()
    {
        return $this->belongsTo(Exercice::class, 'exercice_id');
    }

    public function activite()
    {
        return $this->belongsTo(PtbaElement::class, 'activite_element_id');
    }

    public function ligne()
    {
        return $this->belongsTo(LigneBudgetaire::class, 'ligne_budgetaire_id');
    }

    public function avenants()
    {
        return $this->hasMany(Avenant::class)->orderBy('date_avenant');
    }

    public function etapes()
    {
        return $this->hasMany(MarcheEtape::class)->orderBy('numero');
    }

    public function livrables()
    {
        return $this->hasMany(Livrable::class)->orderBy('date_prevue');
    }

    public function factures()
    {
        return $this->hasMany(Facture::class)->orderBy('date_facture');
    }

    public function operations()
    {
        return $this->hasMany(Operation::class)->orderBy('id');
    }

    /** Montant du marché augmenté des avenants : plafond des décaissements liés. */
    public function plafond(): string
    {
        return Argent::plus($this->montant, Argent::somme($this->avenants()->pluck('montant')));
    }
}
