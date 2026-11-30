<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class MarcheEtape extends Modele
{
    use Auditable;

    protected $table = 'marche_etapes';

    public const NUMEROS = [1 => 'Lancement', 2 => 'Évaluation', 3 => 'Attribution', 4 => 'Exécution'];

    protected $casts = ['date_etape' => 'date'];
}
