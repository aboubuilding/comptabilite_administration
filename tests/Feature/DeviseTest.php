<?php

use App\Models as M;
use App\Services\ControleCredits;
use App\Services\Execution\DepenseService;
use App\Services\Ptba\StructurePtbaService;
use App\Support\Argent;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Monde;

/*
 * Lot 6b : devises. XOF (FCFA) est la référence ; une saisie peut être en devise avec son taux, et « montant » est
 * sa contre-valeur XOF (montant × taux, arrondi au centime). Contrôles et cumuls en XOF. Une correction garde la
 * devise et le taux de la saisie corrigée. Les phases d'une dépense peuvent être en devises différentes (décision B).
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba(); // ligne A1 : État 25 M, BM 35 M ; A2 : État 15 M, UE 15 M, PNUD 10 M
    $this->dep = app(DepenseService::class);
    $this->devise = fn (string $code) => M\Devise::where('code', $code)->firstOrFail();
});

function enDevise(Monde $m, string $code, ?string $taux): array
{
    $m->activer();

    return ['devise_id' => M\Devise::where('code', $code)->value('id'), 'taux' => $taux];
}

it('crée XOF, EUR et USD pour chaque organisation, XOF en référence et l\'euro à sa parité fixe', function () {
    expect(M\Devise::orderBy('code')->get()->map(fn ($d) => [$d->code, $d->reference, $d->parite])->all())->toBe([
        ['EUR', false, '655.957000'], ['USD', false, null], ['XOF', true, '1.000000'],
    ]);
    $autre = Monde::creer();
    expect(M\Devise::count())->toBe(3)->and(Tenant::pour($this->m->org->id, fn () => M\Devise::count()))->toBe(3);
    $autre->activer();
});

it('enregistre une saisie en euro à sa contre-valeur FCFA et contrôle en FCFA', function () {
    $op = $this->m->depense($this->ptba, '1000', enDevise($this->m, 'EUR', '655,957'));
    $ev = M\Evenement::where('operation_id', $op->id)->firstOrFail();
    expect([$ev->montant, $ev->montant_devise, $ev->taux, $ev->devise->code])->toBe(['655957.00', '1000.00', '655.957000', 'EUR']);

    // Décision B : engagement en FCFA, décaissement en dollars ; la comparaison se fait en contre-valeur.
    $this->m->saisir($op, 'engagement', '655957');
    // 1 092,36 × 600,5 = 655 962,18 > 655 957 ; 1 092,35 × 600,5 = 655 956,175, arrondi au centime supérieur.
    refuse(fn () => $this->m->payer($op, '1092.36', null, enDevise($this->m, 'USD', '600.5')), 'dépasseraient');
    $paye = $this->m->payer($op, '1092.35', null, enDevise($this->m, 'USD', '600.5'));
    expect($paye->montant)->toBe('655956.18')
        ->and(app(ControleCredits::class)->disponible($this->m->ligne($this->ptba)->id, $this->m->sources['ETAT']->id))->toBe(Argent::moins('25000000', '655956.18'));
});

it('borne la première saisie en devise par le disponible en FCFA', function () {
    // 38 113 € × 655,957 = 25 000 489,14 > 25 M ; 38 112 € × 655,957 = 24 999 833,184.
    refuse(fn () => $this->m->depense($this->ptba, '38113', enDevise($this->m, 'EUR', '655.957')), 'Crédits insuffisants');
    expect($this->m->depense($this->ptba, '38112', enDevise($this->m, 'EUR', '655.957'))->evenements()->value('montant'))->toBe('24999833.18');
});

it('refuse une saisie en devise sans taux valable, en devise inactive ou à contre-valeur nulle', function () {
    refuse(fn () => $this->m->depense($this->ptba, '1000', enDevise($this->m, 'USD', null)), 'Le taux de change est obligatoire pour une saisie en USD');
    foreach (['0', '-600', 'abc', '600,1234567'] as $taux) {
        refuse(fn () => $this->m->depense($this->ptba, '1000', enDevise($this->m, 'USD', $taux)), 'Le taux de change doit être un nombre positif');
    }
    refuse(fn () => $this->m->depense($this->ptba, '0.01', enDevise($this->m, 'USD', '0.1')), 'contre-valeur en FCFA de ce montant est nulle');
    ($this->devise)('USD')->update(['actif' => false]);
    refuse(fn () => $this->m->depense($this->ptba, '1000', enDevise($this->m, 'USD', '600')), 'La devise USD est inactive');
    // En FCFA, un taux transmis est ignoré : le taux vaut toujours 1.
    $op = $this->m->depense($this->ptba, '1000', enDevise($this->m, 'XOF', '3'));
    expect($op->evenements()->first()->only(['montant', 'montant_devise', 'taux']))->toBe(['montant' => '1000.00', 'montant_devise' => '1000.00', 'taux' => '1.000000']);
    expect(M\Operation::count())->toBe(1);
});

it('rectifie et annule dans la devise et au taux de la saisie corrigée', function () {
    $op = $this->m->depense($this->ptba, '1000', enDevise($this->m, 'EUR', '655.957'));
    $ev = M\Evenement::where('operation_id', $op->id)->firstOrFail();
    $u = $this->m->u['compta'];
    $date = $this->m->jour('02-02');

    $r = $this->dep->corriger($ev, 'rectification', ['montant' => '800', 'date_evenement' => $date, 'motif' => 'Remise du fournisseur'], $u);
    expect([$r->montant_devise, $r->montant, $r->taux, $r->devise_id])->toBe(['-200.00', '-131191.40', '655.957000', $ev->devise_id])
        ->and($this->dep->netSaisieDevise($ev))->toBe('800.00')
        ->and($this->dep->netSaisie($ev))->toBe('524765.60');
    refuse(fn () => $this->dep->corriger($ev, 'rectification', ['montant' => '800', 'date_evenement' => $date, 'motif' => 'Sans changement'], $u), '800 EUR');

    $a = $this->dep->corriger($ev, 'annulation', ['date_evenement' => $date, 'motif' => 'Commande abandonnée'], $u);
    expect([$a->montant_devise, $a->montant])->toBe(['-800.00', '-524765.60'])
        ->and($this->dep->netSaisieDevise($ev))->toBe('0.00')->and($this->dep->netSaisie($ev))->toBe('0.00');
});

it('refuse en base une saisie sans taux positif ou de montant en devise incohérent', function () {
    $op = $this->m->depense($this->ptba, '1000');
    $ev = M\Evenement::where('operation_id', $op->id)->firstOrFail();
    expect(fn () => DB::table('evenements')->where('id', $ev->id)->update(['taux' => 0]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('evenements')->where('id', $ev->id)->update(['montant_devise' => -5]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('devises')->where('code', 'XOF')->update(['parite' => 2]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('devises')->where('code', 'EUR')->update(['reference' => true]))->toThrow(QueryException::class);
});

it('gère les devises par l\'administrateur seul, XOF restant la référence', function () {
    $this->actingAs($this->m->u['admin']);
    $this->get('/referentiels/devises')->assertOk()->assertSee('Euro')->assertSee('655.957000');
    $this->postJson('/referentiels/devises', ['code' => 'GBP', 'libelle' => 'Livre sterling', 'parite' => '780,5', 'actif' => '1'])->assertStatus(422)->assertJsonValidationErrors('parite');
    $this->postJson('/referentiels/devises', ['code' => 'GBP', 'libelle' => 'Livre sterling', 'parite' => '780.5', 'actif' => '1'])->assertOk();
    $this->postJson('/referentiels/devises', ['code' => 'gb', 'libelle' => 'X', 'actif' => '1'])->assertStatus(422)->assertJsonValidationErrors('code');
    $this->postJson('/referentiels/devises', ['code' => 'EUR', 'libelle' => 'Doublon', 'actif' => '1'])->assertStatus(422)->assertJsonValidationErrors('code');
    $xof = M\Devise::withoutGlobalScopes()->where('organisation_id', $this->m->org->id)->where('code', 'XOF')->firstOrFail();
    $this->putJson("/referentiels/devises/{$xof->id}", ['code' => 'XOF', 'libelle' => 'FCFA', 'parite' => '1', 'actif' => '0'])->assertStatus(422);
    $this->putJson("/referentiels/devises/{$xof->id}", ['code' => 'XOF', 'libelle' => 'Franc CFA', 'parite' => '1', 'actif' => '1'])->assertOk();

    $this->actingAs($this->m->u['compta']);
    $this->get('/referentiels/devises')->assertOk();
    $this->postJson('/referentiels/devises', ['code' => 'CHF', 'libelle' => 'Franc suisse', 'actif' => '1'])->assertForbidden();
    $this->m->activer();
    expect(M\Devise::pluck('code')->sort()->values()->all())->toBe(['EUR', 'GBP', 'USD', 'XOF'])
        ->and(M\Devise::where('code', 'GBP')->value('parite'))->toBe('780.500000');
});

it('saisit en devise en AJAX et affiche montant, taux et contre-valeur sur la fiche', function () {
    $this->actingAs($this->m->u['compta']);
    $this->get('/depenses/creer')->assertOk()->assertSee('data-devise', false)->assertSee('655,957', false);
    $this->m->activer();
    $credit = $this->m->ligne($this->ptba)->id.':'.$this->m->sources['ETAT']->id;
    $eur = enDevise($this->m, 'EUR', null);
    $this->postJson('/depenses', ['credit' => $credit, 'objet' => 'Mission', 'beneficiaire' => 'Hôtel', 'montant' => '1 000', 'date_evenement' => $this->m->jour('02-01')] + $eur)
        ->assertStatus(422)->assertJsonFragment(['message' => 'Le taux de change est obligatoire pour une saisie en EUR.']);
    $this->postJson('/depenses', ['credit' => $credit, 'objet' => 'Mission', 'beneficiaire' => 'Hôtel', 'montant' => '1 000', 'date_evenement' => $this->m->jour('02-01'), 'taux' => '655,957'] + $eur)->assertOk();
    $this->m->activer();
    $op = M\Operation::where('objet', 'Mission')->firstOrFail();
    $this->get('/depenses/'.$op->id)->assertOk()->assertSee('655 957')->assertSee('1 000 EUR × 655,957')->assertSee('Nouveau montant (EUR)');
    $this->m->activer();
    $this->actingAs($this->m->u['admin'])->get('/audit/parcours/'.$op->id)->assertOk()->assertSee('1 000 EUR × 655,957');
});

it('cloisonne les devises par organisation', function () {
    $autre = Monde::creer();
    $eurAutre = M\Devise::where('code', 'EUR')->value('id');
    $this->m->activer();
    $credit = $this->m->ligne($this->ptba)->id.':'.$this->m->sources['ETAT']->id;
    $this->actingAs($this->m->u['compta'])->postJson('/depenses', ['credit' => $credit, 'objet' => 'Intrusion', 'beneficiaire' => 'X', 'montant' => '1000',
        'date_evenement' => $this->m->jour('02-01'), 'devise_id' => $eurAutre, 'taux' => '655.957'])->assertStatus(422)->assertJsonValidationErrors('devise_id');
    $this->actingAs($this->m->u['admin'])->putJson("/referentiels/devises/{$eurAutre}", ['code' => 'EUR', 'libelle' => 'Euro', 'actif' => '0'])->assertNotFound();
    expect(Tenant::pour($autre->org->id, fn () => M\Devise::where('code', 'EUR')->value('actif')))->toBeTrue();
});

it('fait respecter en exécution la part de chaque source fixée pour la composante', function () {
    $s = app(StructurePtbaService::class);
    $u = $this->m->u['compta'];
    $c1 = $this->m->noeud($this->ptba, 'C1');
    $s->recalculerFinancementComposante($c1, $u); // C1 / État : 40 M = A1 25 M + A2 15 M.
    $etat = $this->m->sources['ETAT']->id;
    $a2 = fn (string $montant) => $this->m->depense($this->ptba, $montant, ['ligne_budgetaire_id' => $this->m->ligne($this->ptba, 'A2')->id]);

    foreach ([$this->m->depense($this->ptba, '25000000'), $a2('15000000')] as $op) {
        $this->m->saisir($op, 'engagement', $op->evenements()->value('montant'));
        $this->m->payer($op, $op->evenements()->value('montant'));
    }
    $decaisseC1 = Argent::somme(M\Evenement::where('type_phase', 'decaissement')->where('statut', 'valide')
        ->whereIn('operation_id', M\Operation::where('source_id', $etat)->select('id'))->pluck('montant'));
    expect($decaisseC1)->toBe(M\ComposanteFinancement::where('ptba_element_id', $c1->ptba_element_id)->where('source_id', $etat)->value('montant'));

    // Plus rien sur la source État dans la composante, ni par une activité ni en déplaçant ses crédits.
    refuse(fn () => $a2('1'), 'Crédits insuffisants');
    refuse(fn () => $s->definirBudgetActivite($this->m->noeud($this->ptba, 'A2'), '40000000', [$etat => '10000000', $this->m->sources['UE']->id => '20000000', $this->m->sources['PNUD']->id => '10000000'], $u),
        'passeraient sous le montant déjà décaissé');
    refuse(fn () => $s->definirFinancementComposante($c1, [$etat => '39000000', $this->m->sources['BM']->id => '36000000', $this->m->sources['UE']->id => '15000000', $this->m->sources['PNUD']->id => '10000000'], $u),
        'Composante C1, source ETAT');
});
