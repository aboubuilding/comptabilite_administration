<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Aucune donnée réelle n'est créée par défaut. Les profils, niveaux et circuits sont initialisés à
     * l'activation de chaque organisation.
     * - Démonstration : SEED_DEMO=true dans .env (défaut de .env.example), ou
     *   php artisan db:seed --class=DemoSeeder.
     * - Premier Super Administrateur en production : php artisan ptba:super-admin.
     */
    public function run(): void
    {
        if (! config('app.seed_demo')) {
            $this->command?->info('SEED_DEMO désactivé : aucune donnée créée. Mettre SEED_DEMO=true dans .env '
                .'pour charger la démonstration, ou lancer php artisan ptba:super-admin.');

            return;
        }

        if (app()->isProduction()) {
            $this->command?->error('SEED_DEMO ignoré : les données de démonstration sont interdites en production.');

            return;
        }

        $this->call(DemoSeeder::class);
    }
}
