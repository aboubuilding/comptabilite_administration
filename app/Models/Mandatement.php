<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Enums\StatutOperation;
use App\Models\Concerns\AvecSaisie;
use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class Mandatement extends Modele implements Dossier
{
    use Auditable, AvecSaisie, AvecPieces;

    protected $table = 'mandatements';

    protected $casts = ['montant' => 'decimal:2', 'date_mandat' => 'date', 'service_fait_le' => 'date', 'statut' => StatutOperation::class, 'soumis_le' => 'datetime', 'valide_le' => 'datetime', 'annule_le' => 'datetime'];

    public function engagement()
    {
        return $this->belongsTo(Engagement::class);
    }

    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }

    public function attestant()
    {
        return $this->belongsTo(User::class, 'service_fait_atteste_par');
    }

    public function decaissements()
    {
        return $this->hasMany(Decaissement::class)->orderBy('id');
    }



    public function directionDossier(): ?int
    {
        return $this->engagement->direction_id;
    }

    public function libelleDossier(): string
    {
        return 'Mandat '.$this->reference;
    }

    public function urlDossier(): string
    {
        return route('mandatements.show', $this->id);
    }
}
