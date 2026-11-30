<?php

namespace App\Models;

use App\Support\Audit\Auditable;

class AffectationRole extends Modele
{
    use Auditable;

    protected $table = 'affectations_roles';

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function direction()
    {
        return $this->belongsTo(Direction::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }
}
