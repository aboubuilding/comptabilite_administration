<?php

namespace App\Models;

use App\Support\Audit\Auditable;

/** Bénéficiaire d'une dépense qui n'est pas un fournisseur : agent, partenaire, association, population… */
class Beneficiaire extends Modele
{
    use Auditable;

    protected $table = 'beneficiaires';

    public const TYPES = ['agent' => 'Agent ou personnel', 'partenaire' => 'Partenaire institutionnel', 'association' => 'Association ou ONG', 'population' => 'Population ou ménages', 'autre' => 'Autre'];

    protected $casts = ['actif' => 'boolean'];

    public function operations()
    {
        return $this->hasMany(Operation::class)->orderBy('id');
    }
}
