<?php

use App\Models as M;
use App\Models\JournalAudit;
use App\Services\PlateformeTableauService;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Support\Argent;
use App\Support\Tenancy\Tenant;
use Tests\Support\Monde;

/*
 * Lot 11 : tableau de bord de la plateforme (administrateur général, consolidation entre organisations, chaque
 * consultation journalisée) et alertes du tableau de bord d'une organisation.
 */

beforeEach(function () {
    // Organisation A : deux PTBA (200 M de crédits), 6 M décaissés. Organisation B : un PTBA (100 M), 15 M décaissés.
    $this->a = Monde::creer();
    $this->ptbaA = $this->a->ptba('PTBA-A1');
    $this->a->ptba('PTBA-A2');
    $this->a->depensePayee($this->ptbaA, '6000000');
    $this->b = Monde::creer();
    $this->ptbaB = $this->b->ptba('PTBA-B1');
    $this->b->depensePayee($this->ptbaB, '15000000', ['ligne_budgetaire_id' => $this->b->ligne($this->ptbaB, 'A2')->id, 'source_id' => $this->b->sources['UE']->id]);
    Tenant::oublier();
    $this->super = $this->a->u['super'];
});

it('consolide les organisations actives : totaux sommés, taux sur les cumuls, chaque organisation lue dans son contexte', function () {
    $this->actingAs($this->super);
    $t = app(PlateformeTableauService::class)->construire();
    $parSigle = collect($t['organisations'])->keyBy(fn ($r) => $r['organisation']->id);
    expect($parSigle[$this->a->org->id]['totaux'])->toMatchArray(['credit' => '200000000.00', 'paye' => '6000000.00'])
        ->and($parSigle[$this->b->org->id]['totaux'])->toMatchArray(['credit' => '100000000.00', 'paye' => '15000000.00'])
        ->and($parSigle[$this->a->org->id]['ptbas'])->toBe(2)->and($parSigle[$this->b->org->id]['depenses'])->toBe(1);
    // Le total est la somme des organisations lues (la base de test peut en contenir d'autres) ; le taux est celui des cumuls.
    $rows = collect($t['organisations']);
    $credit = Argent::somme($rows->pluck('totaux.credit'));
    $paye = Argent::somme($rows->pluck('totaux.paye'));
    $moyenne = Argent::somme($rows->map(fn ($r) => $r['totaux']['taux_decaissement'] ?? '0')->all());
    expect($t['totaux'])->toMatchArray(['credit' => $credit, 'paye' => $paye, 'taux_decaissement' => Argent::taux($paye, $credit)])
        ->and(Tenant::id())->toBeNull(); // le contexte d'organisation est restauré
    // Pour nos deux organisations : 21 M décaissés sur 300 M de crédits = 7,00 %, non la moyenne de 3 % et 15 %.
    $deux = $rows->whereIn('organisation.id', [$this->a->org->id, $this->b->org->id]);
    expect(Argent::taux(Argent::somme($deux->pluck('totaux.paye')), Argent::somme($deux->pluck('totaux.credit'))))->toBe('7.00')
        ->and($moyenne)->not->toBeNull();
});

it('affiche le tableau de la plateforme, le journalise, et le réserve à l\'administrateur général', function () {
    $avant = JournalAudit::where('action', 'consultation_tableau_plateforme')->count();
    $this->actingAs($this->super);
    $this->get('/plateforme/tableau-de-bord')->assertOk()->assertSee('par-organisation', false)->assertSee('Organisations actives')->assertSee($this->a->org->nom)->assertSee($this->b->org->nom);
    expect(JournalAudit::where('action', 'consultation_tableau_plateforme')->count())->toBe($avant + 1)
        ->and(JournalAudit::where('action', 'consultation_tableau_plateforme')->latest('id')->first()->user_id)->toBe($this->super->id);
    // Un administrateur d'organisation n'y a pas accès.
    $this->actingAs($this->a->u['admin']);
    $this->get('/plateforme/tableau-de-bord')->assertForbidden();
    $this->actingAs($this->a->u['directeur']);
    $this->get('/plateforme/tableau-de-bord')->assertForbidden();
});

it('signale les demandes en attente et ignore les organisations qui ne sont pas actives', function () {
    $this->b->org->forceFill(['statut' => 'suspendue'])->save();
    $c = Monde::creer();
    $c->org->forceFill(['statut' => 'en_attente'])->save();
    Tenant::oublier();
    $t = app(PlateformeTableauService::class)->construire();
    expect($t['par_statut']['en_attente'])->toBe(1)->and($t['par_statut']['suspendue'])->toBe(1)
        ->and($t['a_approuver']->pluck('id')->all())->toContain($c->org->id);
    // Suspendue : accessible à l'administrateur général ; en attente : pas d'exécution lue.
    expect(collect($t['organisations'])->pluck('organisation.id')->all())->toContain($this->b->org->id)->not->toContain($c->org->id);
    $this->actingAs($this->super);
    $this->get('/plateforme/tableau-de-bord')->assertOk()->assertSee('a-approuver', false);
});

it('affiche sur le tableau de bord d\'une organisation les saisies en attente et les écarts, sans rien montrer d\'une autre', function () {
    // Org A : réalisation de 10 % sur A1, puis 25 M décaissés (41,67 % du coût) : dépense en avance sur le physique.
    $this->a->activer();
    $a1 = M\Indicateur::where('ptba_id', $this->ptbaA->id)->firstOrFail();
    app(SuiviPhysiqueService::class)->realiser($a1, ['quantite' => '10', 'date_effective' => $this->a->jour('04-01')], $this->a->u['compta']);
    $op = $this->a->depense($this->ptbaA, '19000000');
    $this->a->saisir($op, 'engagement', '19000000');
    $this->a->payer($op, '19000000');                    // 6 M + 19 M = 25 M sur A1

    $this->actingAs($this->a->u['admin']);
    $page = $this->get('/tableau-de-bord?exercice_id=tous')->assertOk();
    $page->assertSee('alertes-ecarts', false)->assertSee('Dépense en avance sur le physique')->assertSee('A1 — Activité 1')->assertSee('En attente de validation');
    $this->a->activer();

    // L'autre organisation ne voit ni cette alerte ni ces montants.
    $this->actingAs($this->b->u['admin']);
    $this->get('/tableau-de-bord?exercice_id=tous')->assertOk()->assertDontSee('Dépense en avance sur le physique')->assertSee('Aucun écart au-delà de');
});
