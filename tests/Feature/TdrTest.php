<?php

use App\Models as M;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\Execution\DegagementService;
use App\Services\Execution\EngagementService;
use App\Services\MarcheService;
use App\Services\Ptba\ArbreBudgetaire;
use App\Services\Ptba\PtbaService;
use App\Services\Ptba\StructurePtbaService;
use App\Services\TdrService;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\UploadedFile;
use Tests\Support\Monde;

beforeEach(function () {
    $this->m = Monde::creer();
    $this->tdrs = app(TdrService::class);
});

/** TDR sur l'activité de la ligne L1 (par défaut). */
function nouveauTdr(Monde $m, M\Ptba $ptba, string $montant = '10000000', string $ligne = 'L1'): M\Tdr
{
    return app(TdrService::class)->creer($ptba, $m->ligne($ptba, $ligne)->ptba_element_id, ['titre' => 'Étude', 'montant' => $montant], $m->u['compta']);
}

function saisieMarche(Monde $m, array $extra = []): array
{
    return $extra + ['objet' => 'M', 'type' => 'marche', 'mode_passation' => 'Appel d\'offres ouvert', 'exercice_id' => $m->exercice->id,
        'fournisseur_id' => $m->fournisseur->id, 'montant' => '5000000'];
}

it('crée un TDR sur une activité, utilisable aussitôt', function () {
    $ptba = $this->m->ptba();
    $composante = $this->m->noeud($ptba, 'C1')->ptba_element_id;
    refuse(fn () => $this->tdrs->creer($ptba, $composante, ['titre' => 'X', 'montant' => '1000'], $this->m->u['compta']), 'Choisissez une activité');

    $tdr = nouveauTdr($this->m, $ptba);
    expect($tdr->reference)->toStartWith('TDR-')->and($tdr->statut)->toBe('actif')
        ->and($this->m->engagement($ptba, '1000000', ['tdr_id' => $tdr->id])->tdr_id)->toBe($tdr->id);
});

it('plafonne les engagements au montant du TDR', function () {
    $ptba = $this->m->ptba();
    $tdr = nouveauTdr($this->m, $ptba, '10000000');
    $this->m->engagement($ptba, '9000000', ['tdr_id' => $tdr->id]);

    refuse(fn () => $this->m->engagement($ptba, '1000001', ['tdr_id' => $tdr->id]), 'Montant du TDR dépassé');
    expect($this->m->engagement($ptba, '1000000', ['tdr_id' => $tdr->id])->exists)->toBeTrue();
});

it('reste facultatif, et exclut un TDR d\'une autre activité, annulé ou cumulé avec un marché', function () {
    $ptba = $this->m->ptba();
    expect($this->m->engagement($ptba, '1000000')->tdr_id)->toBeNull();

    $autre = nouveauTdr($this->m, $ptba, '5000000', 'L2');
    refuse(fn () => $this->m->engagement($ptba, '1000', ['tdr_id' => $autre->id]), 'relève d\'une autre activité');

    $tdr = nouveauTdr($this->m, $ptba);
    $marche = app(MarcheService::class)->enregistrer(saisieMarche($this->m, ['ligne_budgetaire_id' => $this->m->ligne($ptba)->id]), $this->m->u['compta']);
    // Le marché est lui aussi un élément d'exécution : son activité vient de la ligne.
    expect($marche->activite_element_id)->toBe($this->m->ligne($ptba)->ptba_element_id);
    refuse(fn () => $this->m->engagement($ptba, '1000', ['tdr_id' => $tdr->id, 'marche_id' => $marche->id]), 'pas aux deux');

    $this->tdrs->annuler($tdr, 'Mission abandonnée', $this->m->u['compta']);
    refuse(fn () => $this->m->engagement($ptba, '1000', ['tdr_id' => $tdr->id]), 'est annulé');
});

it('refuse un engagement qui ne relève pas de l\'activité du marché', function () {
    $ptba = $this->m->ptba();
    $service = app(MarcheService::class);
    $marche = $service->enregistrer(saisieMarche($this->m, ['activite_element_id' => $this->m->ligne($ptba, 'L2')->ptba_element_id]), $this->m->u['compta']);
    $service->changerStatut($marche, 'attribue', null, $this->m->u['compta']);
    refuse(fn () => $this->m->engagement($ptba, '1000', ['marche_id' => $marche->id]), 'relève d\'une autre activité');
});

it('mesure l\'engagé, le mandaté et le décaissé d\'un TDR, dégagements déduits et annulations exclues', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $tdr = nouveauTdr($this->m, $ptba, '10000000');
    $e = $this->m->engagement($ptba, '6000000', ['tdr_id' => $tdr->id]);
    $mandat = $this->m->mandat($e, '4000000');
    $this->m->paiement($mandat, '1500000');
    app(\App\Services\Execution\DecaissementService::class)->annuler($this->m->paiement($mandat, '500000'), $u, 'Virement rejeté');
    app(EngagementService::class)->annuler($this->m->engagement($ptba, '1000000', ['tdr_id' => $tdr->id]), $u, 'Doublon de saisie');
    app(DegagementService::class)->creer($e, ['montant' => '500000', 'motif' => 'Reliquat libéré'], $u);

    $suivi = app(CreditRepositoryInterface::class)->avancement('tdr_id', [$tdr->id])[$tdr->id];
    expect($suivi)->toBe(['engage' => '5500000.00', 'mandate' => '4000000.00', 'paye' => '1500000.00']);

    $this->actingAs($u)->get("/tdrs/{$tdr->id}")->assertOk()->assertSee('55,00 %')->assertSee('40,00 %')->assertSee('15,00 %');
    $this->get('/tdrs')->assertOk()->assertSee($tdr->reference)->assertSee('data-testid="avancement-paye"', false);
    expect(substr($this->get("/tdrs/{$tdr->id}/pdf")->assertOk()->getContent(), 0, 4))->toBe('%PDF');
});

it('protège le montant et l\'annulation d\'un TDR engagé, et trace les changements', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $tdr = nouveauTdr($this->m, $ptba, '10000000');
    $e = $this->m->engagement($ptba, '4000000', ['tdr_id' => $tdr->id]);

    refuse(fn () => $this->tdrs->modifier($tdr, ['titre' => 'Étude', 'montant' => '3999999'], $u), 'ne peut pas descendre');
    refuse(fn () => $this->tdrs->annuler($tdr, 'Tentative d\'annulation', $u), 'des engagements s\'appuient');
    $this->tdrs->modifier($tdr, ['titre' => 'Étude révisée', 'montant' => '4000000'], $u);

    app(EngagementService::class)->annuler($e, $u, 'Erreur de saisie');
    $this->tdrs->annuler($tdr->fresh(), 'Mission abandonnée', $u);
    expect($tdr->fresh()->statut)->toBe('annule')
        ->and(M\JournalAudit::where('objet_type', 'Tdr')->where('objet_id', $tdr->id)->count())->toBeGreaterThanOrEqual(3);
});

it('cloisonne les TDR par organisation, y compris leurs pièces', function () {
    $ptba = $this->m->ptba();
    $tdr = nouveauTdr($this->m, $ptba);
    $this->m->piece($tdr, 'tdr', $this->m->u['compta']);
    $piece = $tdr->pieces()->first();

    $b = Monde::creer();
    $ptbaB = $b->ptba('P-B');
    // Un TDR étranger n'existe pas pour l'autre organisation, même désigné par son identifiant.
    expect(M\Tdr::find($tdr->id))->toBeNull();
    expect(fn () => $b->engagement($ptbaB, '1000', ['tdr_id' => $tdr->id]))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    foreach (["/tdrs/{$tdr->id}", "/tdrs/{$tdr->id}/pdf", "/tdrs/{$tdr->id}/modifier", "/pieces/{$piece->id}", '/tdrs/creer?activite='.$tdr->activite_element_id] as $url) {
        Tenant::oublier();
        $this->actingAs($b->u['compta'])->get($url)->assertNotFound();
    }
    Tenant::oublier();
    $this->actingAs($b->u['compta'])->post("/tdrs/{$tdr->id}/annuler", ['motif' => 'Intrusion'])->assertNotFound();
    Tenant::oublier();
    $this->actingAs($b->u['compta'])->from('/tdrs/creer')->post('/tdrs', ['activite_element_id' => $tdr->activite_element_id, 'titre' => 'Intrusion', 'montant' => '1000'])
        ->assertSessionHasErrors('activite_element_id');
    Tenant::oublier();
    $this->actingAs($b->u['compta'])->post("/pieces/Tdr/{$tdr->id}", ['categorie' => 'tdr', 'fichier' => UploadedFile::fake()->create('a.pdf', 2, 'application/pdf')])->assertNotFound();
});

it('réserve la rédaction des TDR au droit dédié', function () {
    $ptba = $this->m->ptba();
    $activite = $this->m->ligne($ptba)->ptba_element_id;
    refuse(fn () => $this->tdrs->creer($ptba, $activite, ['titre' => 'X', 'montant' => '1000'], $this->m->u['directeur']), 'pas le droit');
    $this->actingAs($this->m->u['directeur'])->get('/tdrs')->assertOk()->assertDontSee('Nouveau TDR');
});

it('permet à l\'administrateur de créer un PTBA', function () {
    $this->actingAs($this->m->u['admin'])->get('/ptbas')->assertOk()->assertSee('Nouveau PTBA');
    $this->get('/ptbas/creer')->assertOk();
});

it('saisit le budget sur les activités et le cumule vers les composantes puis le PTBA', function () {
    $ptba = $this->m->ptba();
    $v = $ptba->versionCourante();
    $structure = app(StructurePtbaService::class);
    $u = $this->m->u['compta'];
    $ligne = ['code' => 'L9', 'libelle' => 'Ligne', 'cout_prevu' => '1000', 'credits' => []];
    refuse(fn () => $structure->enregistrerLigne($v, $ligne + ['ptba_element_id' => null], $u), 'niveau d\'une activité');
    refuse(fn () => $structure->enregistrerLigne($v, $ligne + ['ptba_element_id' => $this->m->noeud($ptba, 'C1')->ptba_element_id], $u), 'niveau d\'une activité');

    $this->m->engagement($ptba, '7000000');
    app(PtbaService::class)->figerBudgetInitial($ptba, $u);
    $arbre = app(ArbreBudgetaire::class)->construire($ptba->fresh(), $v, app(SituationRepositoryInterface::class)->lignes(['ptba_id' => $ptba->id]));
    $c = $arbre['racines'][0];

    expect($arbre['racines'])->toHaveCount(1)->and($c['type'])->toBe('composante')
        ->and(array_map(fn ($a) => $a['figures']['cout'], $c['enfants']))->toBe(['60000000.00', '40000000.00'])
        ->and($c['figures']['cout'])->toBe('100000000.00')->and($arbre['total']['cout'])->toBe('100000000.00')
        ->and($arbre['total']['initial'])->toBe('100000000.00')
        ->and($c['enveloppe']['budget'])->toBe('100000000.00')->and($c['enveloppe']['reparti'])->toBe('100000000.00')
        ->and($c['enfants'][0]['figures']['engage'])->toBe('7000000.00')->and($arbre['total']['engage'])->toBe('7000000.00')
        ->and($c['enfants'][0]['resultats'])->toHaveCount(1);
});

it('crée composante, budget puis actions depuis l\'arbre, et rouvre la fenêtre après une erreur', function () {
    $u = $this->m->u['compta'];
    $this->actingAs($u)->post('/ptbas', ['code' => 'P-UI', 'intitule' => 'PTBA', 'exercice_id' => $this->m->exercice->id, 'direction_id' => $this->m->direction->id, 'responsable_id' => $u->id])->assertRedirect();
    $ptba = Tenant::pour($this->m->org->id, fn () => M\Ptba::where('code', 'P-UI')->firstOrFail());
    $this->get("/ptbas/{$ptba->id}")->assertOk()->assertSee('Ce PTBA est vide')->assertSee('id="ajout-composante-0"', false);

    $this->post("/ptbas/{$ptba->id}/elements", ['_modale' => 'ajout-composante-0', 'type' => 'composante', 'code' => 'C1', 'libelle' => 'Première composante', 'budget' => '5000'])->assertSessionHas('succes');
    $page = $this->get("/ptbas/{$ptba->id}")->assertOk()
        ->assertSee('Ajouter une composante')->assertSee('Ajouter une activité')->assertSee('Gérer le budget')
        ->assertDontSee('Ajouter un axe')->assertDontSee('objectif stratégique')->getContent();
    expect($page)->toContain('data-testid="niveau-C1"');
    $id = Tenant::pour($this->m->org->id, fn () => M\PtbaElement::where('ptba_id', $ptba->id)->value('id'));

    $this->put("/ptbas/{$ptba->id}/elements/{$id}/budget", ['_modale' => "budget-composante-{$id}", 'budget' => '8000'])->assertSessionHas('succes');
    $this->post("/ptbas/{$ptba->id}/elements", ['type' => 'activite', 'parent_id' => $id, 'code' => 'A1', 'libelle' => 'Activité'])->assertSessionHas('succes');
    $this->get("/ptbas/{$ptba->id}")->assertSee('Ajouter un TDR')->assertSee('Ajouter un marché')->assertSee('Budgétiser')->assertSee('Aucun résultat attendu');

    $this->from("/ptbas/{$ptba->id}")->post("/ptbas/{$ptba->id}/elements", ['_modale' => 'ajout-composante-0', 'type' => 'composante', 'code' => 'C1', 'libelle' => 'Doublon'])->assertSessionHas('erreur');
    expect($this->get("/ptbas/{$ptba->id}")->getContent())->toMatch('/id="ajout-composante-0"[^>]*data-rouvrir/');
});
