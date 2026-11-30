<?php

namespace App\Support;

use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\DB;

/** Références uniques par organisation, sans collision en accès simultané (ligne de séquence verrouillée). */
final class References
{
    public static function suivante(string $prefixe, int $annee): string
    {
        $org = Tenant::exiger();

        return DB::transaction(function () use ($org, $prefixe, $annee) {
            $cle = ['organisation_id' => $org, 'type' => $prefixe, 'annee' => $annee];
            // « ON DUPLICATE KEY UPDATE » prend d'emblée un verrou exclusif : pas d'interblocage dû au
            // passage d'un verrou partagé (INSERT IGNORE) à un verrou exclusif (FOR UPDATE).
            DB::table('sequences_references')->upsert([$cle + ['dernier_numero' => 0]], array_keys($cle), ['organisation_id']);
            $ligne = DB::table('sequences_references')->where($cle)->lockForUpdate()->first();
            $numero = $ligne->dernier_numero + 1;
            DB::table('sequences_references')->where('id', $ligne->id)->update(['dernier_numero' => $numero]);

            return sprintf('%s-%d-%06d', $prefixe, $annee, $numero);
        }, 3);
    }
}
