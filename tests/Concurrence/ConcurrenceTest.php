<?php

use App\Models\Decaissement;
use App\Models\Engagement;
use App\Models\Tdr;
use App\Services\Execution\EngagementService;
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

function demandeEngagement(Monde $m, $ptba, string $montant): array
{
    return ['ligne_budgetaire_id' => $m->ligne($ptba)->id, 'source_id' => $m->sources['ETAT']->id, 'montant' => $montant,
        'date_engagement' => $m->jour('02-01'), 'objet' => 'Achat simultané', 'fournisseur_id' => $m->fournisseur->id];
}

it('n\'accepte qu\'une des deux saisies simultanées qui dépassent ensemble le disponible', function () {
    foreach (range(1, 3) as $essai) {
        // Disponible : 25 M sur L1/État. Deux demandes de 15 M.
        $demande = demandeEngagement($this->m, $this->ptba, '15000000');
        uneSeule(ensemble($this->m, [['engager', 0, $demande], ['engager', 0, $demande]]), 'Crédits insuffisants');
        expect(Engagement::where('statut', 'valide')->count())->toBe(1);
        app(EngagementService::class)->annuler(Engagement::where('statut', 'valide')->first(), $this->m->u['compta'], 'Remise à zéro');
    }
});

it('empêche deux corrections simultanées de dépasser le disponible', function () {
    $a = $this->m->engagement($this->ptba, '10000000');
    $b = $this->m->engagement($this->ptba, '10000000');
    // Il reste 5 M : les deux corrections demandent chacune 5 M de plus.
    $plus = fn ($e) => ['corriger', $e->id, $this->m->saisieEngagement($e, ['montant' => '15000000'])];
    uneSeule(ensemble($this->m, [$plus($a), $plus($b)]), 'Crédits insuffisants');
    expect(Argent::somme(Engagement::pluck('montant')))->toBe('25000000.00');
});

it('empêche le double paiement simultané d\'un même reliquat', function () {
    $mandat = $this->m->mandat($this->m->engagement($this->ptba, '10000000'), '10000000');
    uneSeule(ensemble($this->m, [
        ['payer', $mandat->id, $this->m->saisiePaiement('10000000', 'VIR-A')],
        ['payer', $mandat->id, $this->m->saisiePaiement('10000000', 'VIR-B')],
    ]), 'reste à payer');
    expect(Decaissement::where('mandatement_id', $mandat->id)->count())->toBe(1);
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
