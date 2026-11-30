<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class PtbaFinancement extends Modele
{
    use Auditable;

    protected $table = 'ptba_financements';

    protected $casts = ['montant' => 'decimal:2'];

    public function source()
    {
        return $this->belongsTo(SourceFinancement::class, 'source_id');
    }
}
