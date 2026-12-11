<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

/**
 * Saisie datée d'une phase d'une dépense. Une réalisation est positive ; une rectification (signée) ou une
 * annulation (négative) corrige une réalisation à sa propre date, sans effacer l'original.
 * Montant : contre-valeur XOF (montant_devise × taux, arrondi au centime) ; tous les contrôles et cumuls portent sur elle.
 * Si la phase exige une validation, l'événement est « en attente » jusqu'à la décision d'un autre utilisateur.
 */
class Evenement extends Modele implements Dossier
{
    use Auditable, AvecPieces;

    public const NATURES = ['realisation' => 'Réalisation', 'rectification' => 'Rectification', 'annulation' => 'Annulation'];

    public const STATUTS = ['en_attente' => 'En attente de validation', 'valide' => 'Validé', 'rejete' => 'Rejeté', 'retire' => 'Retiré'];

    public const COULEURS = ['en_attente' => 'warning', 'valide' => 'success', 'rejete' => 'danger', 'retire' => 'secondary'];

    /** Module de permissions associé à chaque type de phase. */
    public const MODULES = ['engagement' => 'engagements', 'ordonnancement' => 'mandatements', 'decaissement' => 'decaissements', 'autre' => 'engagements'];

    public const MODES_PAIEMENT = ['virement' => 'Virement', 'cheque' => 'Chèque', 'especes' => 'Espèces', 'mobile_money' => 'Mobile money'];

    protected $table = 'evenements';

    protected $casts = ['montant' => 'decimal:2', 'montant_devise' => 'decimal:2', 'taux' => 'decimal:6', 'date_evenement' => 'date', 'service_fait_le' => 'date', 'valide_le' => 'datetime'];

    /** Devise de la saisie ; « montant » est toujours la contre-valeur XOF de « montant_devise » au « taux ». */
    public function devise()
    {
        return $this->belongsTo(Devise::class);
    }

    public function enDevise(): bool
    {
        return $this->devise && ! $this->devise->reference;
    }

    public function source()
    {
        return $this->belongsTo(SourceFinancement::class, 'source_id');
    }

    /** Les événements saisis ensemble (un par source), le porteur de la référence et des pièces en tête. */
    public function saisieComplete()
    {
        return $this->groupe
            ? self::query()->where('operation_id', $this->operation_id)->where('groupe', $this->groupe)->orderBy('rang')
            : self::query()->whereKey($this->id);
    }

    public function operation()
    {
        return $this->belongsTo(Operation::class);
    }

    public function phase()
    {
        return $this->belongsTo(CircuitPhase::class, 'circuit_phase_id');
    }

    public function origine()
    {
        return $this->belongsTo(Evenement::class, 'evenement_origine_id');
    }

    public function corrections()
    {
        return $this->hasMany(Evenement::class, 'evenement_origine_id')->orderBy('id');
    }

    public function saisisseur()
    {
        return $this->belongsTo(User::class, 'saisi_par');
    }

    public function validePar()
    {
        return $this->belongsTo(User::class, 'valide_par');
    }

    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }

    public function compte()
    {
        return $this->belongsTo(CompteTresorerie::class, 'compte_tresorerie_id');
    }

    public function module(): string
    {
        return self::MODULES[$this->type_phase] ?? 'engagements';
    }

    public function directionDossier(): ?int
    {
        return Operation::whereKey($this->operation_id)->value('direction_id');
    }

    public function libelleDossier(): string
    {
        return self::NATURES[$this->nature].' n° '.$this->id.' de la dépense '.Operation::whereKey($this->operation_id)->value('reference');
    }

    public function urlDossier(): string
    {
        return route('depenses.show', $this->operation_id);
    }
}
