<?php

namespace App\Models;

use App\Contracts\Dossier;
use App\Enums\StatutPtba;
use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class PtbaVersion extends Modele implements Dossier
{
    use Auditable, AvecPieces;

    protected $table = 'ptba_versions';

    /** « remplacee » et « abandonnee » : versions héritées de l'ancien circuit, conservées pour l'historique. */
    public const STATUTS = ['en_vigueur' => 'Budget actualisé', 'figee' => 'Budget initial (figé)', 'remplacee' => 'Ancienne version', 'abandonnee' => 'Brouillon abandonné'];

    protected $casts = ['budget_total' => 'decimal:2', 'valide_le' => 'datetime'];

    public function ptba()
    {
        return $this->belongsTo(Ptba::class);
    }

    public function elements()
    {
        return $this->hasMany(ElementVersion::class)->orderBy('ordre')->orderBy('code');
    }

    public function couts()
    {
        return $this->hasMany(LigneCout::class);
    }

    public function credits()
    {
        return $this->hasMany(Credit::class);
    }

    public function financements()
    {
        return $this->hasMany(PtbaFinancement::class);
    }

    /** Répartition par source du budget des composantes. */
    public function financementsComposantes()
    {
        return $this->hasMany(ComposanteFinancement::class);
    }

    /** Programmation financière mensuelle des activités. */
    public function programmationsFinancieres()
    {
        return $this->hasMany(ProgrammationFinanciere::class);
    }

    public function cibles()
    {
        return $this->hasMany(IndicateurCible::class);
    }

    public function programmations()
    {
        return $this->hasMany(Programmation::class);
    }

    public function modifiable(): bool
    {
        return $this->statut === 'en_vigueur' && $this->ptba->statut === StatutPtba::EnCours;
    }

    public function directionDossier(): ?int
    {
        return $this->ptba->direction_id;
    }

    public function libelleDossier(): string
    {
        return $this->ptba->code.' — '.self::STATUTS[$this->statut];
    }

    public function urlDossier(): string
    {
        return route('ptbas.show', $this->ptba_id);
    }
}
