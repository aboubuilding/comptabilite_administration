<?php

namespace App\Models;

use App\Support\Audit\Auditable;
use Illuminate\Support\Facades\DB;

class Role extends Modele
{
    use Auditable;

    protected $table = 'roles';

    public function permissions(): array
    {
        return DB::table('role_permission')->where('role_id', $this->id)->pluck('permission')->all();
    }

    public function affectations()
    {
        return $this->hasMany(AffectationRole::class);
    }
}
