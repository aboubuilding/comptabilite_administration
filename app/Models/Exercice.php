<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class Exercice extends Modele
{
    use Auditable;

    protected $table = 'exercices_budgetaires';

    public const STATUTS = ['preparation' => 'En préparation', 'ouvert' => 'Ouvert', 'cloture' => 'Clôturé', 'archive' => 'Archivé'];

    protected $casts = ['date_debut' => 'date', 'date_fin' => 'date'];

    public function ptbas()
    {
        return $this->hasMany(Ptba::class, 'exercice_id');
    }

    public function estOuvert(): bool
    {
        return $this->statut === 'ouvert';
    }
}
