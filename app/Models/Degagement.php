<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Enums\StatutOperation;
use App\Models\Concerns\AvecSaisie;
use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class Degagement extends Modele implements Dossier
{
    use Auditable, AvecSaisie, AvecPieces;

    protected $table = 'degagements';

    protected $casts = ['montant' => 'decimal:2', 'statut' => StatutOperation::class, 'soumis_le' => 'datetime', 'valide_le' => 'datetime', 'annule_le' => 'datetime'];

    public function engagement()
    {
        return $this->belongsTo(Engagement::class);
    }



    public function directionDossier(): ?int
    {
        return $this->engagement->direction_id;
    }

    public function libelleDossier(): string
    {
        return 'Dégagement '.$this->reference;
    }

    public function urlDossier(): string
    {
        return route('engagements.show', $this->engagement_id);
    }
}
