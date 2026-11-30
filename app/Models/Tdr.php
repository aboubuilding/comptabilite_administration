<?php

namespace App\Models;

use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

/** Termes de référence : élément d'exécution d'une activité, utilisable sans circuit de validation. */
class Tdr extends Modele
{
    use Auditable, AvecPieces;

    protected $table = 'tdrs';

    public const STATUTS = ['actif' => 'Actif', 'annule' => 'Annulé'];

    /** Rubriques rédigées de la fiche : colonne => intitulé. */
    public const RUBRIQUES = ['contexte' => 'Contexte et justification', 'objectifs' => 'Objectifs',
        'resultats_attendus' => 'Résultats attendus', 'methodologie' => 'Méthodologie'];

    protected $casts = ['montant' => 'decimal:2', 'date_debut' => 'date', 'date_fin' => 'date', 'annule_le' => 'datetime'];

    public function ptba()
    {
        return $this->belongsTo(Ptba::class);
    }

    public function activite()
    {
        return $this->belongsTo(PtbaElement::class, 'activite_element_id');
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function engagements()
    {
        return $this->hasMany(Engagement::class)->orderBy('id');
    }

    public function directionId(): ?int
    {
        return $this->ptba->direction_id;
    }

    public function estActif(): bool
    {
        return $this->statut === 'actif';
    }
}
