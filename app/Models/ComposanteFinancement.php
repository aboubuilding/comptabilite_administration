<?php

namespace App\Models;

use App\Support\Audit\Auditable;

/** Part d'une source dans le budget d'une composante, pour une version du PTBA : plafond de ses activités sur cette source. */
class ComposanteFinancement extends Modele
{
    use Auditable;

    protected $table = 'composante_financements';

    protected $casts = ['montant' => 'decimal:2'];

    public function source()
    {
        return $this->belongsTo(SourceFinancement::class, 'source_id');
    }
}
