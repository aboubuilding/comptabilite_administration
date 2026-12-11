<?php

namespace App\Support;

use App\Models\User;
use App\Support\Tenancy\Tenant;

/** Menu filtré selon les permissions. */
final class Menu
{
    public static function pour(User $user): array
    {
        $menu = [];
        if (Tenant::id() !== null) {
            foreach (config('menu') as $groupe => $entrees) {
                $liens = [];
                foreach ($entrees as [$libelle, $route, $params, $permission, $icone]) {
                    if ($permission !== null && ! $user->peut($permission)) {
                        continue;
                    }
                    $hors = ($params['rattachement'] ?? null) === 'hors_ptba';
                    $actif = match (true) {
                        $route === 'referentiels.index' => request()->route('ref') === $params[0],
                        $route === 'guide' => false,
                        $route === 'depenses.index' => request()->routeIs('depenses.index', 'depenses.show') && (request('rattachement') === 'hors_ptba') === $hors,
                        str_ends_with($route, '.index') => request()->routeIs(substr($route, 0, -5).'*'),
                        default => request()->routeIs($route),
                    };
                    $liens[] = ['libelle' => $libelle, 'url' => route($route, $params), 'icone' => $icone, 'actif' => $actif];
                }
                if ($liens) {
                    $menu[$groupe] = $liens;
                }
            }
        }
        if ($user->est_super_admin) {
            $menu['Plateforme'] = [
                ['libelle' => 'Tableau de bord', 'url' => route('plateforme.tableau'), 'icone' => 'speedometer2', 'actif' => request()->routeIs('plateforme.tableau')],
                ['libelle' => 'Organisations', 'url' => route('plateforme.organisations.index'), 'icone' => 'buildings', 'actif' => request()->routeIs('plateforme.organisations.*')],
                ['libelle' => 'Journal plateforme', 'url' => route('plateforme.journal'), 'icone' => 'journal-text', 'actif' => request()->routeIs('plateforme.journal')],
            ];
        }

        return $menu;
    }
}
