<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('ne crée aucune donnée quand SEED_DEMO est désactivé', function () {
    config(['app.seed_demo' => false]);
    $avant = User::count();
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe($avant);
});

it('charge la démonstration quand SEED_DEMO est activé, sans doublon au second passage', function () {
    config(['app.seed_demo' => true]);
    $this->seed(DatabaseSeeder::class);
    $nombre = User::count();
    $this->seed(DatabaseSeeder::class);

    expect(User::where('email', 'superadmin@demo.test')->exists())->toBeTrue()
        ->and(User::count())->toBe($nombre);
});

it('refuse la démonstration en production même si SEED_DEMO est activé', function () {
    config(['app.seed_demo' => true]);
    app()->detectEnvironment(fn () => 'production');
    $avant = User::count();
    app(DatabaseSeeder::class)->run();

    expect(User::count())->toBe($avant);
});
