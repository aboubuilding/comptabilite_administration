<?php

namespace App\Support;

use App\Support\Tenancy\Tenant;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/** Règles « exists » et « unique » toujours limitées à l'organisation courante. */
final class Regles
{
    public static function existe(string $table, string $colonne = 'id'): Exists
    {
        return Rule::exists($table, $colonne)->where('organisation_id', Tenant::id() ?? 0);
    }

    public static function unique(string $table, string $colonne, ?int $sauf = null): Unique
    {
        return Rule::unique($table, $colonne)->where('organisation_id', Tenant::id() ?? 0)->ignore($sauf);
    }
}
