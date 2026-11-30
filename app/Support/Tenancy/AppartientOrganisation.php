<?php

namespace App\Support\Tenancy;

use App\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;

trait AppartientOrganisation
{
    public static function bootAppartientOrganisation(): void
    {
        static::addGlobalScope('organisation', function (Builder $q) {
            $id = Tenant::id();
            $id === null
                ? $q->whereRaw('1 = 0')
                : $q->where($q->getModel()->qualifyColumn('organisation_id'), $id);
        });

        // organisation_id vient toujours du contexte, jamais de la requête.
        static::creating(function ($m) {
            $m->organisation_id = Tenant::exiger();
        });

        static::updating(function ($m) {
            if ($m->isDirty('organisation_id')) {
                throw new \LogicException('Une donnée ne change pas d\'organisation.');
            }
        });
    }

    public function initializeAppartientOrganisation(): void
    {
        $this->guarded = array_unique(array_merge($this->guarded, ['organisation_id']));
    }

    public function organisation()
    {
        return $this->belongsTo(Organisation::class);
    }
}
