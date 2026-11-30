<?php

use App\Models\Engagement;
use App\Models\Mandatement;
use App\Models\Ptba;
use App\Models\User;
use App\Services\Execution\DecaissementService;
use App\Services\Execution\EngagementService;
use App\Services\TdrService;
use App\Support\References;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Illuminate\Contracts\Console\Kernel;

// Processus concurrent des tests : php worker.php <action> <organisation> <utilisateur> <id> <depart> <données en base64>
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
    fwrite(STDERR, 'Base de test attendue.');
    exit(2);
}

[, $action, $org, $userId, $id, $depart, $donnees] = $argv;
$donnees = json_decode(base64_decode($donnees), true);
Tenant::definir((int) $org);
$user = User::findOrFail($userId);
while (microtime(true) < (float) $depart) {
    usleep(1000);
}
try {
    match ($action) {
        'engager' => app(EngagementService::class)->creer($donnees, $user),
        'corriger' => app(EngagementService::class)->modifier(Engagement::findOrFail($id), $donnees, $user),
        'payer' => app(DecaissementService::class)->creer(Mandatement::findOrFail($id), $donnees, $user),
        'tdr' => app(TdrService::class)->creer(Ptba::findOrFail($id), $donnees['activite'], $donnees, $user),
        'reference' => print (References::suivante('TST', 2026).' '),
    };
    echo 'OK';
} catch (RegleMetier $e) {
    echo 'REFUS '.$e->getMessage();
} catch (Throwable $e) {
    echo 'ERREUR '.$e::class.' '.$e->getMessage();
}
