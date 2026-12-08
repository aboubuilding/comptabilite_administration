<?php

use App\Models as M;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\Ptba\PtbaService;
use App\Services\Ptba\StructurePtbaService;
use App\Support\Tenancy\Tenant;
use Tests\Support\Monde;

/*
 * Lot 3 : budget par activité et par source, répartition des composantes par source, contributions du PTBA,
 * programmation financière mensuelle. Tout dépassement est bloqué (option A du 2026-12-08).
 * PTBA de Monde : C1 (100 M) ; A1 = 60 M (État 25, BM 35) ; A2 = 40 M (État 15, UE 15, PNUD 10) ;
 * contributions annoncées : État 40, BM 35, UE 15, PNUD 10.
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->s = app(StructurePtbaService::class);
    $this->u = $this->m->u['compta'];
    $this->ptba = $this->m->ptba();
});

function sources(Monde $m, array $montants): array
{
    return collect($montants)->mapWithKeys(fn ($v, $code) => [$m->sources[$code]->id => $v])->all();
}

it('budgétise une activité par source en AJAX, sur une seule ligne tenue par le système', function () {
    $a1 = $this->m->noeud($this->ptba, 'A1');
    Tenant::oublier();
    $url = "/ptbas/{$this->ptba->id}/elements/{$a1->ptba_element_id}/budget-activite";
    $this->actingAs($this->u)->putJson($url, ['cout' => '58 000 000', 'credits' => sources($this->m, ['ETAT' => '23 000 000', 'BM' => '35 000 000'])])
        ->assertOk()->assertJsonStructure(['message', 'redirection']);
    // Les financements ne dépassent pas le budget : refus métier rendu en 422.
    $this->actingAs($this->u)->putJson($url, ['cout' => '1000', 'credits' => sources($this->m, ['ETAT' => '2000'])])->assertStatus(422);
    // Une composante ne se budgétise pas comme une activité.
    $c1 = Tenant::pour($this->m->org->id, fn () => $this->m->noeud($this->ptba, 'C1'));
    $this->actingAs($this->u)->putJson("/ptbas/{$this->ptba->id}/elements/{$c1->ptba_element_id}/budget-activite", ['cout' => '1'])->assertStatus(422);

    $this->m->activer();
    $lignes = M\LigneBudgetaire::where('ptba_element_id', $a1->ptba_element_id)->get();
    expect($lignes)->toHaveCount(1)->and($lignes[0]->code)->toBe('A1')
        ->and(M\Credit::where('ligne_budgetaire_id', $lignes[0]->id)->where('ptba_version_id', $this->ptba->version_en_vigueur_id)->pluck('montant', 'source_id')->all())
        ->toEqual(sources($this->m, ['ETAT' => '23000000.00', 'BM' => '35000000.00']))
        ->and(M\JournalAudit::where('objet_type', 'Credit')->where('user_id', $this->u->id)->exists())->toBeTrue();

    // La ligne suit le code de l'activité.
    $this->s->modifierElement($a1, ['code' => 'A1-BIS', 'libelle' => 'Renommée'], $this->u);
    expect($lignes[0]->fresh()->code)->toBe('A1-BIS')->and($lignes[0]->fresh()->libelle)->toBe('Renommée');
});

it('plafonne chaque source par les contributions annoncées et le coût des activités par le budget total', function () {
    $a2 = $this->m->noeud($this->ptba, 'A2');
    // État : 25 + 15 = 40 annoncés ; 1 franc de plus sur l'État est refusé, même si le budget total le permettait.
    refuse(fn () => $this->s->definirBudgetActivite($a2, '40000000', sources($this->m, ['ETAT' => '15000001', 'UE' => '14999999', 'PNUD' => '10000000']), $this->u),
        'Source ETAT : les composantes du PTBA totaliseraient');
    refuse(fn () => $this->s->definirBudget($this->ptba->versionCourante(), '100000000', sources($this->m, ['ETAT' => '39999999', 'BM' => '35000000', 'UE' => '15000000', 'PNUD' => '10000000']), $this->u),
        'Source ETAT');
    refuse(fn () => $this->s->definirBudget($this->ptba->versionCourante(), '99999999', sources($this->m, ['ETAT' => '40000000', 'BM' => '35000000', 'UE' => '15000000', 'PNUD' => '10000000']), $this->u),
        'Budget total du PTBA dépassé');
    expect($this->ptba->versionCourante()->fresh()->budget_total)->toBe('100000000.00');
});

it('répartit une composante par source, plafonne ses activités source par source et refuse de baisser une part sous l\'utilisé', function () {
    $v = $this->ptba->versionCourante();
    $c1 = $this->m->noeud($this->ptba, 'C1');
    $a2 = $this->m->noeud($this->ptba, 'A2');

    // Recalcul : cumul des activités, budget de la composante = somme des parts.
    $this->s->recalculerFinancementComposante($c1, $this->u);
    expect(M\ComposanteFinancement::where('ptba_version_id', $v->id)->pluck('montant', 'source_id')->all())
        ->toEqual(sources($this->m, ['ETAT' => '40000000.00', 'BM' => '35000000.00', 'UE' => '15000000.00', 'PNUD' => '10000000.00']))
        ->and($c1->fresh()->budget)->toBe('100000000.00');

    // Option A : baisser la part État sous les 40 M déjà répartis est refusé.
    refuse(fn () => $this->s->definirFinancementComposante($c1, sources($this->m, ['ETAT' => '30000000', 'BM' => '45000000', 'UE' => '15000000', 'PNUD' => '10000000']), $this->u),
        'Composante C1, source ETAT : ses activités et sous-composantes totaliseraient 40 000 000 FCFA pour une part de 30 000 000 FCFA');
    // Une activité ne déplace pas son financement vers une source sans part dans la composante.
    refuse(fn () => $this->s->definirBudgetActivite($a2, '40000000', sources($this->m, ['ETAT' => '15000000', 'UE' => '15000000', 'BM' => '10000000']), $this->u),
        'Composante C1, source BM');
    // Le budget d'une composante répartie suit sa répartition.
    refuse(fn () => $this->s->definirBudgetComposante($c1, '120000000', $this->u), 'sa répartition par source');

    // Hausse cohérente, du haut vers le bas : PTBA, puis composante, puis activité.
    $this->s->definirBudget($v, '105000000', sources($this->m, ['ETAT' => '45000000', 'BM' => '35000000', 'UE' => '15000000', 'PNUD' => '10000000']), $this->u);
    $this->s->definirFinancementComposante($c1, sources($this->m, ['ETAT' => '45000000', 'BM' => '35000000', 'UE' => '15000000', 'PNUD' => '10000000']), $this->u);
    $this->s->definirBudgetActivite($a2, '45000000', sources($this->m, ['ETAT' => '20000000', 'UE' => '15000000', 'PNUD' => '10000000']), $this->u);
    expect($c1->fresh()->budget)->toBe('105000000.00');

    // Toutes les parts vides suppriment la répartition ; le budget reste.
    $this->s->definirFinancementComposante($c1, [], $this->u);
    expect(M\ComposanteFinancement::where('ptba_version_id', $v->id)->count())->toBe(0)->and($c1->fresh()->budget)->toBe('105000000.00');
});

it('programme les décaissements mensuels d\'une activité dans son budget et les compare au décaissé', function () {
    $a1 = $this->m->noeud($this->ptba, 'A1');
    refuse(fn () => $this->s->programmerActivite($a1, [1 => '30000000', 2 => '30000001'], $this->u), 'la programmation financière (60 000 001 FCFA) dépasse son budget');
    $this->s->programmerActivite($a1, [4 => '20 000 000', 6 => '10000000', 7 => ''], $this->u);
    expect(M\ProgrammationFinanciere::where('ptba_element_id', $a1->ptba_element_id)->orderBy('mois')->pluck('montant', 'mois')->all())
        ->toBe([4 => '20000000.00', 6 => '10000000.00']);
    // Le budget de l'activité ne descend pas sous sa programmation.
    refuse(fn () => $this->s->definirBudgetActivite($a1, '25000000', sources($this->m, ['ETAT' => '10000000', 'BM' => '15000000']), $this->u), 'dépasse son budget');

    // Décaissement d'avril comparé au programmé d'avril.
    $this->m->mobiliser('ETAT', '5000000', $this->ptba);
    $op = $this->m->depense($this->ptba, '5000000');
    $this->m->saisir($op, 'engagement', '5000000');
    $this->m->payer($op, '3000000');
    $mois = (int) substr($this->m->jour('04-01'), 5, 2);
    Tenant::oublier();
    $this->actingAs($this->u)->get("/ptbas/{$this->ptba->id}?onglet=suivi")->assertOk()
        ->assertSee('data-testid="programmation-A1"', false)->assertSee('20 000 000');
    $this->m->activer();
    expect(app(SituationRepositoryInterface::class)->payeParElementEtMois(['ptba_id' => $this->ptba->id])[$a1->ptba_element_id][$mois])
        ->toBe('3000000.00');

    // Formulaire en page (12 champs), envoyé en AJAX.
    Tenant::oublier();
    $this->actingAs($this->u)->get("/ptbas/{$this->ptba->id}/elements/{$a1->ptba_element_id}/programmation")->assertOk()->assertSee('Avril (FCFA)');
    $this->actingAs($this->u)->putJson("/ptbas/{$this->ptba->id}/elements/{$a1->ptba_element_id}/programmation", ['mois' => [1 => '70000000']])->assertStatus(422);
});

it('reprend répartition et programmation dans le budget initial figé et la duplication', function () {
    $c1 = $this->m->noeud($this->ptba, 'C1');
    $this->s->recalculerFinancementComposante($c1, $this->u);
    $this->s->programmerActivite($this->m->noeud($this->ptba, 'A1'), [5 => '1000000'], $this->u);
    $photo = app(PtbaService::class)->figerBudgetInitial($this->ptba, $this->u);
    expect(M\ComposanteFinancement::where('ptba_version_id', $photo->id)->count())->toBe(4)
        ->and(M\ProgrammationFinanciere::where('ptba_version_id', $photo->id)->value('montant'))->toBe('1000000.00');
    refuse(fn () => $this->s->programmerActivite(M\ElementVersion::with('version')->where('ptba_version_id', $photo->id)->where('code', 'A1')->first(), [5 => '1'], $this->u),
        'figé ne se modifie pas');
});

it('affiche le budget par source à chaque niveau et la fiche avec ses fenêtres de saisie', function () {
    $this->s->recalculerFinancementComposante($this->m->noeud($this->ptba, 'C1'), $this->u);
    $a1 = $this->m->noeud($this->ptba, 'A1');
    Tenant::oublier();
    $this->actingAs($this->u)->get("/ptbas/{$this->ptba->id}?onglet=budget")->assertOk()
        ->assertSee('data-testid="financement-C1"', false)->assertSee('répartie par source')->assertSee('data-testid="financement-A2"', false);
    $this->actingAs($this->u)->get("/ptbas/{$this->ptba->id}/elements/{$a1->ptba_element_id}?modale=budget")->assertOk()
        ->assertSee('data-testid="budget-sources"', false)->assertSee('Disponible dans la composante')->assertSee('data-rouvrir', false);
    $this->actingAs($this->m->u['directeur'])->get("/ptbas/{$this->ptba->id}/elements/{$a1->ptba_element_id}")->assertOk()->assertDontSee('Budgétiser par source');
});

it('isole les saisies par organisation et réserve la saisie au profil autorisé', function () {
    $a1 = $this->m->noeud($this->ptba, 'A1');
    $c1 = $this->m->noeud($this->ptba, 'C1');
    $autre = Monde::creer();
    Tenant::oublier();
    $base = "/ptbas/{$this->ptba->id}/elements";
    foreach ([['put', "$base/{$a1->ptba_element_id}/budget-activite"], ['put', "$base/{$c1->ptba_element_id}/financement"],
        ['post', "$base/{$c1->ptba_element_id}/financement/recalculer"], ['put', "$base/{$a1->ptba_element_id}/programmation"],
        ['get', "$base/{$a1->ptba_element_id}/programmation"]] as [$methode, $url]) {
        $this->actingAs($autre->u['compta'])->{$methode.'Json'}($url, [])->assertNotFound();
        $this->actingAs($this->m->u['directeur'])->{$methode.'Json'}($url, [])->assertForbidden();
    }
    $this->m->activer();
    expect(M\ComposanteFinancement::count())->toBe(0);
});
