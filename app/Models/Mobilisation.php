<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Enums\StatutOperation;
use App\Models\Concerns\AvecSaisie;
use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class Mobilisation extends Modele implements Dossier
{
    use Auditable, AvecSaisie, AvecPieces;

    protected $table = 'mobilisations';

    protected $casts = ['montant' => 'decimal:2', 'date_mobilisation' => 'date', 'statut' => StatutOperation::class, 'soumis_le' => 'datetime', 'valide_le' => 'datetime', 'annule_le' => 'datetime'];

    public function source()
    {
        return $this->belongsTo(SourceFinancement::class, 'source_id');
    }

    public function ptba()
    {
        return $this->belongsTo(Ptba::class);
    }

    public function exercice()
    {
        return $this->belongsTo(Exercice::class, 'exercice_id');
    }



    public function directionDossier(): ?int
    {
        return $this->ptba?->direction_id;
    }

    public function libelleDossier(): string
    {
        return 'Mobilisation '.$this->reference;
    }

    public function urlDossier(): string
    {
        return route('mobilisations.show', $this->id);
    }
}
