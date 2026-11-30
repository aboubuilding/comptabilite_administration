<?php

namespace App\Support\Audit;

/** Trace automatiquement création, modification (anciennes et nouvelles valeurs) et suppression. */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($m) => Journal::tracer('creation', $m, null, $m->getAttributes()));

        static::updated(function ($m) {
            $apres = array_diff_key($m->getChanges(), ['updated_at' => 1, 'remember_token' => 1]);
            if ($apres === []) {
                return;
            }
            $avant = [];
            foreach (array_keys($apres) as $cle) {
                $avant[$cle] = $m->getRawOriginal($cle);
            }
            Journal::tracer(array_key_exists('statut', $apres) ? 'changement_statut' : 'modification', $m, $avant, $apres);
        });

        static::deleted(fn ($m) => Journal::tracer('suppression', $m, $m->getAttributes()));
    }
}
