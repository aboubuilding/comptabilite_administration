<?php

namespace App\Models;

class ImportLigne extends Modele
{
    protected $table = 'import_lignes';

    protected $casts = ['brut' => 'array', 'donnees' => 'array', 'erreurs' => 'array'];
}
