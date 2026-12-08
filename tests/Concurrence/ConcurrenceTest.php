<?php

use App\Models\Evenement;
use App\Models\Operation;
use App\Models\Tdr;
use App\Services\Execution\DepenseService;
use App\Support\Argent;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Monde;

// Les processus concurrents ne voient que des données validées : pas de transaction englobante.
uses(DatabaseTruncation::class);

beforeEach(function () {
    Storage::fake('local');
    Tenant::oublier();
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba();
});

/** Lance les appels [action, identifiant, données] au même instant et retourne leurs sorties. */
function ensemble(Monde $m, array $appels): array
{
    $depart = (string) (microtime(true) + 3);
    $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => config('database.connections.mysql.database'), 'QUEUE_CONNECTION' => 'sync', 'CACHE_STORE' => 'array'];
    $processus = collect($appels)->map(fn ($a) => Process::path(base_path())->env($env)->timeout(60)
        ->start([PHP_BINARY, 'tests/Concurrence/worker.php', $a[0], (string) $m->org->id, (string) $m->u['compta']->id, (string) $a[1], $depart, base64_encode(json_encode($a[2] ?? []))]));
    $sorties = $processus->map(fn ($p) => trim($p->wait()->output()))->all();
    Tenant::definir($m->org->id);

    return $sorties;
}

/** Exactement une réussite et un refus portant le message attendu. */
function uneSeule(array $sorties, string $refus): void
{
    expect(collect($sorties)->filter(fn ($s) => $s === 'OK'))->toHaveCount(1, implode(' / ', $sorties))
        ->and(collect($sorties)->filter(fn ($s) => str_starts_with($s, 'REFUS') && str_contains($s, $refus)))->toHaveCount(1, implode(' / ', $sorties));
}

/** Dépense ordonnancée et engagée du même montant, prête à être décaissée. */
function engagee(Monde $m, $ptba, string $montant): Operation
{
    $op = $m->depense($ptba, $montant);
    $m->saisir($op, 'engagement', $montant);

    return $op;
}

/** Décaissé validé et net de toutes les dépenses (corrections comprises). */
function decaisse(): string
{
    return Argent::somme(Evenement::where('type_phase', 'decaissement')->where('statut', 'valide')->pluck('montant'));
}

it('n\'accepte qu\'un des deux décaissements simultanés qui dépassent ensemble le disponible', function () {
    foreach (range(1, 3) as $essai) {
        // Disponible : 25 M sur L1/État. Deux dépenses engagées de 15 M, décaissées en même temps.
        $a = engagee($this->m, $this->ptba, '15000000');
        $b = engagee($this->m, $this->ptba, '15000000');
        uneSeule(ensemble($this->m, [['payer', $a->id, $this->m->saisiePaiement('15000000')], ['payer', $b->id, $this->m->saisiePaiement('15000000')]]), 'Crédits insuffisants');
        expect(decaisse())->toBe('15000000.00');
        $paye = Evenement::where('type_phase', 'decaissement')->where('nature', 'realisation')->where('statut', 'valide')
            ->whereDoesntHave('corrections')->firstOrFail();
        app(DepenseService::class)->corriger($paye, 'annulation', ['date_evenement' => $this->m->jour('04-02'), 'motif' => 'Remise à zéro'], $this->m->u['compta']);
        expect(decaisse())->toBe('0.00');
    }
});

it('empêche deux rectifications simultanées de dépasser le disponible', function () {
    $a = engagee($this->m, $this->ptba, '15000000');
    $b = engagee($this->m, $this->ptba, '15000000');
    $pa = $this->m->payer($a, '10000000');
    $pb = $this->m->payer($b, '10000000');
    // Il reste 5 M : les deux rectifications portent chacune leur décaissement à 15 M.
    $plus = fn ($e) => ['corriger', $e->id, ['montant' => '15000000', 'date_evenement' => $this->m->jour('04-02'), 'motif' => 'Complément de paiement']];
    uneSeule(ensemble($this->m, [$plus($pa), $plus($pb)]), 'Crédits insuffisants');
    expect(decaisse())->toBe('25000000.00');
});

it('empêche le double décaissement simultané d\'un même engagement', function () {
    $op = engagee($this->m, $this->ptba, '10000000');
    uneSeule(ensemble($this->m, [
        ['payer', $op->id, $this->m->saisiePaiement('10000000', 'VIR-A')],
        ['payer', $op->id, $this->m->saisiePaiement('10000000', 'VIR-B')],
    ]), 'dépasseraient');
    expect(Evenement::where('operation_id', $op->id)->where('type_phase', 'decaissement')->count())->toBe(1);
});

it('empêche deux TDR simultanés de dépasser ensemble le budget de la composante', function () {
    $demande = ['activite' => $this->m->noeud($this->ptba, 'A1')->ptba_element_id, 'titre' => 'Étude', 'montant' => '60000000'];
    uneSeule(ensemble($this->m, [['tdr', $this->ptba->id, $demande], ['tdr', $this->ptba->id, $demande]]), 'C1 dépassé');
    expect(Tdr::count())->toBe(1);
});

it('génère des références sans collision ni interblocage en accès simultané', function () {
    $toutes = collect();
    // Le premier tour crée la séquence, les suivants l'incrémentent.
    foreach (range(1, 3) as $tour) {
        $sorties = ensemble($this->m, array_fill(0, 10, ['reference', 0]));
        expect(collect($sorties)->every(fn ($s) => str_ends_with($s, ' OK')))->toBeTrue(implode(' / ', $sorties));
        $toutes = $toutes->concat(collect($sorties)->map(fn ($s) => explode(' ', $s)[0]));
    }
    expect($toutes->unique())->toHaveCount(30);
});
