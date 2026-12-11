<?php

use App\Models as M;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Services\ControleCredits;
use App\Services\Execution\DepenseService;
use App\Services\Reporting\EtatsService;
use App\Support\Tenancy\Tenant;
use Tests\Support\Monde;

/*
 * Dépense ventilée : une seule dépense, un seul circuit ; chaque saisie est répartie entre les sources de l'activité,
 * et les crédits comme l'enchaînement des phases se contrôlent source par source.
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba(); // ligne A1 : État 25 M, BM 35 M
    $this->dep = app(DepenseService::class);
    $this->etat = $this->m->sources['ETAT']->id;
    $this->bm = $this->m->sources['BM']->id;
});

function ventiler(object $t, array $montants, array $extra = []): M\Operation
{
    $t->m->activer();

    return $t->dep->lancer($extra + ['ligne_budgetaire_id' => $t->m->ligne($t->ptba)->id, 'montants' => $montants,
        'date_evenement' => $t->m->jour('02-01'), 'objet' => 'Achat ventilé', 'fournisseur_id' => $t->m->fournisseur->id], $t->m->u['compta'])->refresh();
}

function disponibles(object $t): array
{
    $t->m->activer();
    $c = app(ControleCredits::class);
    $ligne = $t->m->ligne($t->ptba)->id;

    return [$c->disponible($ligne, $t->etat), $c->disponible($ligne, $t->bm)];
}

it('enregistre une seule dépense avec un montant par source, sans compter la source laissée à zéro', function () {
    $op = ventiler($this, [$this->etat => '4 000 000', $this->bm => '6000000', $this->m->sources['UE']->id => '0']);

    $ev = M\Evenement::where('operation_id', $op->id)->orderBy('rang')->get();
    expect($ev)->toHaveCount(2)->and($ev->pluck('groupe')->unique())->toHaveCount(1)->and($ev[0]->groupe)->not->toBeNull()
        ->and($ev->pluck('montant', 'source_id')->all())->toBe([$this->etat => '4000000.00', $this->bm => '6000000.00'])
        ->and($op->codesSources())->toBe('BM, ETAT')
        ->and(M\Operation::count())->toBe(1);
});

it('contrôle le disponible source par source et n\'enregistre rien si l\'une dépasse', function () {
    refuse(fn () => ventiler($this, [$this->etat => '25000001', $this->bm => '1000']), 'source ETAT');
    refuse(fn () => ventiler($this, [$this->etat => '1000', $this->m->sources['UE']->id => '1000']), 'source UE');
    refuse(fn () => ventiler($this, [$this->etat => '', $this->bm => '0']), 'au moins une source');
    $this->m->activer();
    expect(M\Operation::count())->toBe(0)->and(M\Evenement::count())->toBe(0);
});

it('borne chaque phase par la précédente, source par source', function () {
    $op = ventiler($this, [$this->etat => '4000000', $this->bm => '6000000']);

    // Le total (10 M) est respecté, mais l'État dépasse son ordonnancement.
    refuse(fn () => $this->m->saisir($op, 'engagement', '0', ['montants' => [$this->etat => '5000000', $this->bm => '5000000']]), 'source ETAT');
    refuse(fn () => $this->m->saisir($op, 'engagement', '0', ['montants' => [$this->m->sources['UE']->id => '1000']]), 'source UE');
    refuse(fn () => $this->m->saisir($op, 'engagement', '1000'), 'répartissez');
    $this->m->saisir($op, 'engagement', '0', ['montants' => [$this->etat => '4000000', $this->bm => '1000000']]);

    expect($this->dep->phases($op, $this->bm)->get(1)['valide'])->toBe('1000000.00')
        ->and($this->dep->phases($op)->get(1)['valide'])->toBe('5000000.00');
});

it('décaisse avec une seule référence de transaction et consomme chaque source de sa part', function () {
    $op = ventiler($this, [$this->etat => '4000000', $this->bm => '6000000']);
    $montants = [$this->etat => '4000000', $this->bm => '6000000'];
    $this->m->saisir($op, 'engagement', '0', ['montants' => $montants]);
    expect(disponibles($this))->toBe(['25000000.00', '35000000.00']); // seul le décaissé consomme

    $this->m->payer($op, '0', 'VIR-VENTILE', ['montants' => $montants]);

    expect(disponibles($this))->toBe(['21000000.00', '29000000.00']);
    $autre = $this->m->depense($this->ptba, '1000');
    $this->m->saisir($autre, 'engagement', '1000');
    refuse(fn () => $this->m->payer($autre, '1000', 'VIR-VENTILE'), 'déjà utilisée');
});

it('valide, rejette et retire une saisie répartie d\'un seul bloc', function () {
    reglerCircuit($this->m, ['ordonnancement' => ['validation_requise' => true]]);
    $admin = $this->m->u['admin'];
    $op = ventiler($this, [$this->etat => '4000000', $this->bm => '6000000']);
    $second = M\Evenement::where('operation_id', $op->id)->where('rang', 1)->firstOrFail();

    $this->dep->valider($second, $admin);
    expect(M\Evenement::where('operation_id', $op->id)->pluck('statut')->all())->toBe(['valide', 'valide']);

    $autre = ventiler($this, [$this->etat => '1000', $this->bm => '2000']);
    $this->dep->rejeter(M\Evenement::where('operation_id', $autre->id)->where('rang', 0)->firstOrFail(), $admin, 'Montants à revoir');
    expect(M\Evenement::where('operation_id', $autre->id)->pluck('statut')->all())->toBe(['rejete', 'rejete']);

    $troisieme = ventiler($this, [$this->etat => '1000', $this->bm => '2000']);
    $premier = M\Evenement::where('operation_id', $troisieme->id)->where('rang', 0)->firstOrFail();
    refuse(fn () => $this->dep->modifierEnAttente($premier, ['montant' => '5000', 'date_evenement' => $this->m->jour('02-01')], $this->m->u['compta']), 'montant de chacune');
    refuse(fn () => $this->dep->modifierEnAttente($premier, ['montants' => [$this->etat => '5000'], 'date_evenement' => $this->m->jour('02-01')], $this->m->u['compta']), 'mêmes sources');
    $this->dep->modifierEnAttente($premier, ['montants' => [$this->etat => '3000', $this->bm => '4000'], 'date_evenement' => $this->m->jour('02-01')], $this->m->u['compta']);
    expect(M\Evenement::where('operation_id', $troisieme->id)->orderBy('rang')->pluck('montant')->all())->toBe(['3000.00', '4000.00']);
    $this->dep->retirer($premier->fresh(), $this->m->u['compta']);
    expect(M\Evenement::where('operation_id', $troisieme->id)->pluck('statut')->all())->toBe(['retire', 'retire']);
});

it('exige la pièce de la phase une seule fois pour la saisie répartie', function () {
    reglerCircuit($this->m, ['ordonnancement' => ['pieces_requises' => ['facture']]]);
    $montants = [$this->etat => '4000000', $this->bm => '6000000'];
    refuse(fn () => ventiler($this, $montants), 'exige la pièce');

    $op = $this->dep->lancer(['ligne_budgetaire_id' => $this->m->ligne($this->ptba)->id, 'montants' => $montants, 'date_evenement' => $this->m->jour('02-01'),
        'objet' => 'Avec pièce', 'fournisseur_id' => $this->m->fournisseur->id], $this->m->u['compta'], ['facture' => fichierPdf()]);

    expect(M\PieceJointe::count())->toBe(1)->and(M\Evenement::where('operation_id', $op->id)->count())->toBe(2);
});

it('corrige la part d\'une source sans toucher l\'autre', function () {
    $op = ventiler($this, [$this->etat => '4000000', $this->bm => '6000000']);
    $partBm = M\Evenement::where('operation_id', $op->id)->where('source_id', $this->bm)->firstOrFail();

    $this->dep->corriger($partBm, 'rectification', ['montant' => '5000000', 'date_evenement' => $this->m->jour('02-02'), 'motif' => 'Part revue'], $this->m->u['compta']);

    expect($this->dep->phases($op, $this->bm)->first()['valide'])->toBe('5000000.00')
        ->and($this->dep->phases($op, $this->etat)->first()['valide'])->toBe('4000000.00');
});

it('limite les montants des états à la source filtrée et cloisonne par organisation', function () {
    $op = ventiler($this, [$this->etat => '4000000', $this->bm => '6000000']);
    $this->m->activer();

    $etat = app(EtatsService::class)->construire('mandatements', ['source_id' => $this->bm]);
    expect($etat->lignes)->toHaveCount(1)->and($etat->lignes[0][6])->toBe('BM')->and($etat->lignes[0][9])->toBe('6000000.00');
    $nonSoldes = app(EtatsService::class)->construire('non-soldes', ['source_id' => $this->bm]);
    expect($nonSoldes->lignes[0][8])->toBe('6000000.00');
    expect(app(CreditRepositoryInterface::class)->parOperation([$op->id], [$this->bm])[$op->id]['mandate'])->toBe('6000000.00')
        ->and(app(CreditRepositoryInterface::class)->parOperation([$op->id])[$op->id]['mandate'])->toBe('10000000.00');

    $autre = Monde::creer();
    Tenant::pour($autre->org->id, fn () => expect(app(CreditRepositoryInterface::class)->parOperation([$op->id])[$op->id]['mandate'])->toBe('0.00'));
});

it('propose les activités du PTBA avec le disponible par source, puis enregistre la saisie répartie', function () {
    $ligne = $this->m->ligne($this->ptba)->id;
    $this->actingAs($this->m->u['compta']);

    $this->get('/depenses/creer')->assertOk()->assertSee('data-assistant', false)->assertSee('Première saisie : Ordonnancement')
        ->assertDontSee('Programme d\'investissement public');
    $this->get("/depenses/imputation/{$this->ptba->id}")->assertOk()
        ->assertSee('name="ligne_budgetaire_id" value="'.$ligne.'"', false)->assertSee("montants[{$this->etat}]", false)->assertSee('data-disponible="35000000.00"', false);

    $envoi = ['ligne_budgetaire_id' => $ligne, 'objet' => 'Atelier', 'date_evenement' => $this->m->jour('02-01')];
    $this->postJson('/depenses', $envoi + ['montants' => [$this->etat => '', $this->bm => '']])->assertStatus(422);
    $this->postJson('/depenses', $envoi + ['montants' => [$this->etat => '25000001']])->assertStatus(422);
    $this->postJson('/depenses', $envoi + ['montants' => [$this->etat => '1 000 000', $this->bm => '2000000']])->assertOk();

    $this->m->activer();
    $op = M\Operation::where('objet', 'Atelier')->firstOrFail();
    expect($op->beneficiaire)->toBe('Non précisé')->and($op->codesSources())->toBe('BM, ETAT')
        ->and(M\Evenement::where('operation_id', $op->id)->count())->toBe(2);
    $this->get('/depenses/'.$op->id)->assertOk()->assertSee('1 000 000', false);
});

it('refuse à une autre organisation les activités d\'un PTBA', function () {
    $autre = Monde::creer();
    $this->actingAs($autre->u['admin'])->get("/depenses/imputation/{$this->ptba->id}")->assertNotFound();
});
