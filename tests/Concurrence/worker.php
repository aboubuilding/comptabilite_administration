<?php

use App\Models\CircuitPhase;
use App\Models\Evenement;
use App\Models\Operation;
use App\Models\Ptba;
use App\Models\User;
use App\Services\Execution\DepenseService;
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
        'corriger' => app(DepenseService::class)->corriger(Evenement::findOrFail($id), 'rectification', $donnees, $user),
        'payer' => app(DepenseService::class)->saisir($op = Operation::findOrFail($id),
            CircuitPhase::where('circuit_version_id', $op->circuit_version_id)->where('type', 'decaissement')->firstOrFail(), $donnees, $user),
        'tdr' => app(TdrService::class)->creer(Ptba::findOrFail($id), $donnees['activite'], $donnees, $user),
        'reference' => print (References::suivante('TST', 2026).' '),
    };
    echo 'OK';
} catch (RegleMetier $e) {
    echo 'REFUS '.$e->getMessage();
} catch (Throwable $e) {
    echo 'ERREUR '.$e::class.' '.$e->getMessage();
}
