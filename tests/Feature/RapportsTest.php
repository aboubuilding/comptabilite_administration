<?php

use App\Models as M;
use App\Services\Circuits\CircuitService;
use App\Services\Reporting\EtatsService;
use App\Services\Reporting\SituationService;
use Tests\Support\Monde;

/*
 * Lot 12 : catalogue des rapports (au moins quinze), rangés par thème, chacun à l'écran, en Excel et en PDF avec les
 * mêmes totaux (le parcours complet des exports est dans PagesEtIsolationTest). Deux rapports de plus : dépenses en
 * devises et saisies en attente de validation.
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba();
});

it('range chaque rapport dans un thème et en propose au moins quinze', function () {
    $visibles = collect(EtatsService::CATALOGUE)->filter(fn ($e) => empty($e[3]))->keys();
    $classes = collect(EtatsService::THEMES)->flatten();
    expect($visibles->count())->toBeGreaterThanOrEqual(15)
        ->and($classes->duplicates()->all())->toBe([])
        ->and($classes->sort()->values()->all())->toBe($visibles->sort()->values()->all());
    $this->actingAs($this->m->u['directeur']);
    $page = $this->get('/etats')->assertOk();
    foreach (array_keys(EtatsService::THEMES) as $theme) {
        $page->assertSee($theme);
    }
    foreach ($visibles as $cle) {
        $page->assertSee(EtatsService::CATALOGUE[$cle][0], false);
    }
});

it('totalise les dépenses en devises par devise avec le taux moyen pondéré sur les cumuls', function () {
    $this->m->activer();
    $eur = M\Devise::where('code', 'EUR')->value('id');
    $this->m->depense($this->ptba, '1000', ['devise_id' => $eur, 'taux' => '650']);                  // 650 000 FCFA
    $this->m->depense($this->ptba, '3000', ['devise_id' => $eur, 'taux' => '660']);                  // 1 980 000 FCFA
    $this->m->depense($this->ptba, '500000');                                                         // en FCFA : exclue du rapport
    $etat = app(EtatsService::class)->construire('devises', ['exercice_id' => null]);
    // Les ordonnancements (première phase) sont validés : 4 000 EUR, 2 630 000 FCFA, taux 657,5 (et non la moyenne simple 655).
    expect($etat->lignes)->toHaveCount(1)
        ->and($etat->lignes[0])->toMatchArray([0 => 'EUR — Euro', 1 => 2, 2 => '4000.00', 3 => '2630000.00', 4 => '657.500000'])
        ->and($etat->totaux[3])->toBe('2630000.00');
});

it('liste les saisies en attente avec leur ancienneté, pour un total égal au réservé de la situation', function () {
    $this->m->activer();
    $s = app(CircuitService::class);
    $admin = $this->m->u['admin'];
    $v = $s->nouvelleVersion(M\Circuit::where('code', 'DEFAUT')->firstOrFail(), $admin);
    foreach ($v->phases()->get() as $p) {
        if ($p->type === 'decaissement') {
            $s->modifierPhase($p, ['libelle' => $p->libelle, 'type' => $p->type, 'validation_requise' => true], $admin);
        }
    }
    $s->publier($v->fresh(), $admin);
    $op = $this->m->depense($this->ptba, '5000000');
    $this->m->saisir($op, 'engagement', '5000000');
    $this->m->payer($op, '2000000');

    $etat = app(EtatsService::class)->construire('en-attente', ['exercice_id' => null]);
    expect($etat->lignes)->toHaveCount(1)->and($etat->lignes[0][0])->toBe($op->reference)->and($etat->lignes[0][1])->toBe('Décaissement')->and($etat->lignes[0][5])->toBe(0)
        ->and($etat->totaux[7])->toBe('2000000.00')
        ->and(app(SituationService::class)->totaux(app(SituationService::class)->lignes([]))['attente'])->toBe($etat->totaux[7]);
    $this->actingAs($this->m->u['directeur']);
    $this->get('/etats/en-attente?exercice_id=tous')->assertOk()->assertSee($op->reference);
    $this->m->activer();
    foreach (['xlsx', 'pdf'] as $format) {
        $this->get("/etats/en-attente?exercice_id=tous&format=$format")->assertOk();
        $this->m->activer();
        $this->get("/etats/devises?exercice_id=tous&format=$format")->assertOk();
        $this->m->activer();
    }
});

it('ne montre jamais les saisies d\'une autre organisation dans les nouveaux rapports', function () {
    $autre = Monde::creer();
    $ptbaAutre = $autre->ptba();
    $autre->depense($ptbaAutre, '1000', ['devise_id' => M\Devise::where('code', 'EUR')->value('id'), 'taux' => '655.957', 'objet' => 'OBJET-AUTRE']);
    $this->m->activer();
    expect(app(EtatsService::class)->construire('devises', ['exercice_id' => null])->lignes)->toBe([])
        ->and(app(EtatsService::class)->construire('en-attente', ['exercice_id' => null])->lignes)->toBe([]);
});
