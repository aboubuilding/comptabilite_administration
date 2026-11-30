<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Enums\StatutOperation;
use App\Models\Concerns\AvecSaisie;
use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class Decaissement extends Modele implements Dossier
{
    use Auditable, AvecSaisie, AvecPieces;

    protected $table = 'decaissements';

    public const MODES = ['virement' => 'Virement', 'cheque' => 'Chèque', 'especes' => 'Espèces', 'mobile_money' => 'Mobile money'];

    protected $casts = ['montant' => 'decimal:2', 'date_paiement' => 'date', 'statut' => StatutOperation::class, 'confirme_le' => 'datetime', 'soumis_le' => 'datetime', 'valide_le' => 'datetime', 'annule_le' => 'datetime'];

    public function mandatement()
    {
        return $this->belongsTo(Mandatement::class);
    }

    public function compte()
    {
        return $this->belongsTo(CompteTresorerie::class, 'compte_tresorerie_id');
    }

    public function confirmateur()
    {
        return $this->belongsTo(User::class, 'confirme_par');
    }



    public function directionDossier(): ?int
    {
        return $this->mandatement->engagement->direction_id;
    }

    public function libelleDossier(): string
    {
        return 'Paiement '.$this->reference;
    }

    public function urlDossier(): string
    {
        return route('decaissements.show', $this->id);
    }
}
