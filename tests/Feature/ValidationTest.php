<?php

use App\Models as M;
use App\Models\JournalAudit;
use App\Notifications\SaisieNotification;
use App\Services\Circuits\CircuitService;
use App\Services\Execution\DepenseService;
use App\Services\Reporting\EtatsService;
use App\Services\Reporting\SituationService;
use App\Support\Argent;
use Tests\Support\Monde;

/*
 * Lot 10 : circuit de validation (file des saisies à valider, décision par lot, notifications) et dépenses hors PIP
 * (état par rubrique PIP). La validation reste facultative par phase et l'auteur ne valide jamais sa propre saisie.
 */

function validationExigee(Monde $m, array $phases): void
{
    $m->activer();
    $s = app(CircuitService::class);
    $admin = $m->u['admin'];
    $v = $s->nouvelleVersion(M\Circuit::where('code', 'DEFAUT')->firstOrFail(), $admin);
    foreach ($v->phases()->get() as $p) {
        if (in_array($p->type, $phases, true)) {
            $s->modifierPhase($p, ['libelle' => $p->libelle, 'type' => $p->type, 'validation_requise' => true], $admin);
        }
    }
    $s->publier($v->fresh(), $admin);
}

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba();
    $this->dep = app(DepenseService::class);
    validationExigee($this->m, ['engagement']);
    // Deux dépenses dont l'engagement attend sa validation (saisi par le comptable).
    $this->op1 = $this->m->depense($this->ptba, '4000000');
    $this->e1 = $this->m->saisir($this->op1, 'engagement', '4000000');
    $this->op2 = $this->m->depense($this->ptba, '3000000');
    $this->e2 = $this->m->saisir($this->op2, 'engagement', '3000000');
});

it('prévient les validateurs de la direction, jamais l\'auteur, quand une saisie attend sa validation', function () {
    expect($this->e1->statut)->toBe('en_attente');
    $admin = $this->m->u['admin']->fresh();
    $compta = $this->m->u['compta']->fresh();
    $directeur = $this->m->u['directeur']->fresh();
    expect($admin->unreadNotifications)->toHaveCount(2)                       // une par saisie en attente
        ->and($compta->unreadNotifications)->toHaveCount(0)                    // l'auteur n'est pas prévenu de sa propre saisie
        ->and($directeur->unreadNotifications)->toHaveCount(0);                // pas de droit de validation
    $d = $admin->unreadNotifications->firstWhere('data.operation_id', $this->op1->id)->data;
    expect($d['genre'])->toBe('a_valider')->and($d['message'])->toContain($this->op1->reference)->and($d['operation_id'])->toBe($this->op1->id);
});

it('prévient l\'auteur de la décision, validation ou rejet motivé', function () {
    $this->dep->valider($this->e1, $this->m->u['admin']);
    $this->dep->rejeter($this->e2, $this->m->u['admin'], 'Pièce illisible');
    $notes = $this->m->u['compta']->fresh()->unreadNotifications->pluck('data');
    expect($notes)->toHaveCount(2)
        ->and($notes->pluck('genre')->sort()->values()->all())->toBe(['rejetee', 'validee'])
        ->and($notes->firstWhere('genre', 'rejetee')['message'])->toContain('Pièce illisible')
        // L'administrateur qui décide n'est pas notifié de sa propre décision.
        ->and($this->m->u['admin']->fresh()->unreadNotifications->pluck('data.genre')->unique()->all())->toBe(['a_valider']);
});

it('valide ou rejette par lot, chaque saisie gardant ses contrôles', function () {
    $this->actingAs($this->m->u['admin']);
    $page = $this->get('/validations')->assertOk();
    $page->assertSee($this->op1->reference)->assertSee($this->op2->reference)->assertSee('a-valider-liste', false);
    $this->m->activer();

    $this->postJson('/validations', ['action' => 'valider', 'ids' => [$this->e1->id, $this->e2->id]])->assertOk()->assertJsonFragment(['message' => '2 saisie(s) validée(s).']);
    $this->m->activer();
    expect(M\Evenement::whereIn('id', [$this->e1->id, $this->e2->id])->pluck('statut')->unique()->all())->toBe(['valide'])
        ->and(M\Evenement::find($this->e1->id)->valide_par)->toBe($this->m->u['admin']->id)
        ->and(JournalAudit::where('action', 'validation')->count())->toBe(2);
    $t = app(SituationService::class)->totaux(app(SituationService::class)->lignes(['ptba_id' => $this->ptba->id]));
    expect($t['engage'])->toBe('7000000.00');

    // Rejet par lot : motif obligatoire.
    $op3 = $this->m->depense($this->ptba, '1000000');
    $e3 = $this->m->saisir($op3, 'engagement', '1000000');
    $this->postJson('/validations', ['action' => 'rejeter', 'ids' => [$e3->id], 'motif' => 'x'])->assertStatus(422);
    $this->m->activer();
    $this->postJson('/validations', ['action' => 'rejeter', 'ids' => [$e3->id], 'motif' => 'Montant non justifié'])->assertOk();
    $this->m->activer();
    expect(M\Evenement::find($e3->id))->statut->toBe('rejete')->motif_rejet->toBe('Montant non justifié');
});

it('refuse à un auteur de valider ses propres saisies par lot, et rapporte chaque refus', function () {
    // L'administrateur saisit lui-même une saisie en attente.
    $op = $this->m->depense($this->ptba, '500000', [], $this->m->u['admin']);
    $propre = $this->m->saisir($op, 'engagement', '500000', [], $this->m->u['admin']);
    $this->actingAs($this->m->u['admin']);
    $page = $this->get('/validations')->assertOk();
    $page->assertSee('Mes saisies en attente')->assertSee('data-testid="miennes"', false);
    $this->m->activer();
    $r = $this->postJson('/validations', ['action' => 'valider', 'ids' => [$this->e1->id, $propre->id]])->assertOk();
    expect($r->json('message'))->toContain('1 saisie(s) validée(s).')->toContain('L\'auteur d\'une saisie ne peut pas la valider');
    $this->m->activer();
    expect(M\Evenement::find($propre->id)->statut)->toBe('en_attente')->and(M\Evenement::find($this->e1->id)->statut)->toBe('valide');
    // Rien de validable : erreur claire.
    $this->postJson('/validations', ['action' => 'valider', 'ids' => [$propre->id]])->assertStatus(422);
});

it('réserve la file aux validateurs et ne touche jamais les saisies d\'une autre organisation', function () {
    // Le comptable peut valider, mais pas ses propres saisies : sa file est vide, ses saisies sont à part.
    $this->actingAs($this->m->u['compta']);
    $this->get('/validations')->assertOk()->assertSee('Aucune saisie en attente de votre validation')->assertSee('Mes saisies en attente');
    $this->m->activer();
    $this->postJson('/validations', ['action' => 'valider', 'ids' => [$this->e1->id]])->assertStatus(422);
    $this->m->activer();
    // Le directeur ne valide rien.
    $this->actingAs($this->m->u['directeur']);
    $this->get('/validations')->assertForbidden();
    $this->postJson('/validations', ['action' => 'valider', 'ids' => [$this->e1->id]])->assertForbidden();
    $this->m->activer();

    $autre = Monde::creer();
    $this->actingAs($autre->u['admin']);
    $this->get('/validations')->assertOk()->assertSee('Aucune saisie en attente');
    $autre->activer();
    $this->postJson('/validations', ['action' => 'valider', 'ids' => [$this->e1->id]])->assertStatus(422);
    $this->m->activer();
    expect(M\Evenement::find($this->e1->id)->statut)->toBe('en_attente')
        ->and($autre->u['admin']->fresh()->unreadNotifications)->toHaveCount(0);
});

it('affiche les notifications de l\'utilisateur seul et les marque comme lues', function () {
    $this->actingAs($this->m->u['admin']);
    $this->get('/tableau-de-bord')->assertOk()->assertSee('data-testid="non-lues"', false);
    $this->m->activer();
    $this->get('/notifications')->assertOk()->assertSee($this->op1->reference)->assertSee('Saisie à valider');
    $this->m->activer();
    $this->postJson('/notifications/lues')->assertOk();
    $this->m->activer();
    expect($this->m->u['admin']->fresh()->unreadNotifications)->toHaveCount(0)->and($this->m->u['admin']->fresh()->notifications)->toHaveCount(2);
    // Un autre utilisateur ne voit pas ces notifications.
    $this->actingAs($this->m->u['compta']);
    $this->get('/notifications')->assertOk()->assertDontSee($this->op1->reference)->assertSee('Aucune notification');
    expect(SaisieNotification::TYPES)->toHaveKey('a_valider');
});

it('totalise les dépenses par rubrique PIP et hors PIP comme la situation', function () {
    $this->m->activer();
    $rubrique = M\RubriquePip::create(['code' => 'R1', 'libelle' => 'Rubrique numérique']);
    $pip = $this->m->depense($this->ptba, '2000000', ['inscrit_pip' => true, 'rubrique_pip_id' => $rubrique->id]);
    $this->m->saisir($pip, 'engagement', '2000000');          // en attente (circuit réglé dans beforeEach) : ne compte pas
    $this->dep->valider(M\Evenement::where('operation_id', $pip->id)->where('type_phase', 'engagement')->firstOrFail(), $this->m->u['admin']);
    $this->m->depense($this->ptba, '1000000', ['inscrit_pip' => false]);

    $etat = app(EtatsService::class)->construire('pip-rubriques', ['exercice_id' => null]);
    $par = collect($etat->lignes)->keyBy(1);
    // Hors PIP : les deux dépenses de départ et celle-ci ; leurs engagements en attente ne comptent pas.
    expect($par['Rubrique numérique'])->toMatchArray([0 => 'Inscrit au PIP', 2 => 1, 3 => '2000000.00'])
        ->and($par['Hors PIP'])->toMatchArray([2 => 3, 3 => '0.00', 4 => '8000000.00']);
    $situation = app(SituationService::class)->totaux(app(SituationService::class)->lignes([]));
    expect($etat->totaux[3])->toBe($situation['engage'])->and($etat->totaux[4])->toBe(Argent::plus($situation['mandate'], '0'));
});
