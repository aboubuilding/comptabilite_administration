<?php

namespace App\Models;

use App\Enums\StatutPtba;
use App\Support\Audit\Auditable;

class Ptba extends Modele
{
    use Auditable;

    protected $table = 'ptbas';

    protected $casts = ['date_debut' => 'date', 'date_fin' => 'date', 'statut' => StatutPtba::class, 'financement_partiel_autorise' => 'boolean'];

    public function exercice()
    {
        return $this->belongsTo(Exercice::class, 'exercice_id');
    }

    /** Projet PIP ; null = « PTBA hors projet ». */
    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function direction()
    {
        return $this->belongsTo(Direction::class);
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function versions()
    {
        return $this->hasMany(PtbaVersion::class)->orderBy('numero');
    }

    public function versionEnVigueur()
    {
        return $this->belongsTo(PtbaVersion::class, 'version_en_vigueur_id');
    }

    /** Le budget actualisé : la version que l'on saisit et dont les crédits s'appliquent. */
    public function versionCourante(): PtbaVersion
    {
        return $this->versionEnVigueur()->firstOrFail();
    }

    /** Photo du budget initial, si elle a été prise. */
    public function budgetInitial(): ?PtbaVersion
    {
        return $this->versions()->where('statut', 'figee')->first();
    }

    public function aDesSaisies(): bool
    {
        return Engagement::where('ptba_id', $this->id)->exists() || Mobilisation::where('ptba_id', $this->id)->exists() || Tdr::where('ptba_id', $this->id)->exists();
    }
}
