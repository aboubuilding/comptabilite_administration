<?php

namespace App\Models;

use App\Models\Concerns\AvecPieces;
use App\Support\Argent;
use App\Support\Audit\Auditable;

/** Projet PIP de l'organisation. Il porte au plus un PTBA par exercice ; la somme de leurs budgets ne dépasse pas son coût total. */
class Projet extends Modele
{
    use Auditable, AvecPieces;

    public const STATUTS = ['en_cours' => 'En cours', 'cloture' => 'Clôturé'];

    protected $table = 'projets';

    protected $casts = ['date_debut' => 'date', 'date_fin' => 'date', 'cout_total' => 'decimal:2'];

    public function ptbas()
    {
        return $this->hasMany(Ptba::class);
    }

    public function rubrique()
    {
        return $this->belongsTo(RubriquePip::class, 'rubrique_pip_id');
    }

    public function direction()
    {
        return $this->belongsTo(Direction::class);
    }

    public function enCours(): bool
    {
        return $this->statut === 'en_cours';
    }

    /** Somme des budgets en vigueur de ses PTBA, éventuellement sans l'un d'eux. */
    public function budgetProgramme(?int $saufPtba = null): string
    {
        // Somme faite par MySQL en DECIMAL et lue en texte : jamais de nombre flottant.
        return Argent::str((string) PtbaVersion::query()
            ->join('ptbas', 'ptbas.version_en_vigueur_id', '=', 'ptba_versions.id')
            ->where('ptbas.projet_id', $this->id)->where('ptbas.organisation_id', $this->organisation_id)
            ->when($saufPtba, fn ($q, $id) => $q->where('ptbas.id', '!=', $id))
            ->selectRaw('COALESCE(SUM(ptba_versions.budget_total), 0) AS total')->value('total'));
    }
}
