<?php

use App\Models as M;
use App\Services\ProjetService;
use App\Services\Ptba\PtbaService;
use App\Services\Ptba\StructurePtbaService;
use App\Support\Tenancy\Tenant;
use Tests\Support\Monde;

/* Lot 2 : projets PIP. Un PTBA par projet et par exercice, coût total jamais dépassé (option A : blocage). */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->service = app(ProjetService::class);
    $this->ptbas = app(PtbaService::class);
});

/** Projet couvrant l'exercice courant et le suivant. */
function projet(Monde $m, string $code = 'PIP-1', string $cout = '150000000', array $extra = []): M\Projet
{
    $m->activer();
    $annee = $m->exercice->annee;

    return app(ProjetService::class)->enregistrer($extra + ['code' => $code, 'intitule' => 'Projet '.$code, 'date_debut' => "$annee-01-01",
        'date_fin' => ($annee + 1).'-12-31', 'cout_total' => $cout, 'direction_id' => $m->direction->id], $m->u['compta']);
}

/** Données complètes d'un PTBA pour PtbaService::modifier, avec rattachement au projet. */
function donneesPtba(M\Ptba $ptba, ?int $projetId, array $extra = []): array
{
    return $extra + ['exercice_id' => $ptba->exercice_id, 'direction_id' => $ptba->direction_id, 'responsable_id' => $ptba->responsable_id,
        'code' => $ptba->code, 'intitule' => $ptba->intitule, 'projet_id' => $projetId];
}

function exerciceSuivant(Monde $m): M\Exercice
{
    $m->activer();
    $a = $m->exercice->annee + 1;

    return M\Exercice::create(['annee' => $a, 'date_debut' => "$a-01-01", 'date_fin' => "$a-12-31", 'statut' => 'ouvert']);
}

it('crée un projet en AJAX, le journalise et l\'affiche avec ses PTBA', function () {
    $compta = $this->m->u['compta'];
    Tenant::oublier();
    $annee = $this->m->exercice->annee;
    $reponse = $this->actingAs($compta)->postJson('/projets', ['code' => 'PIP-RES', 'intitule' => 'Résilience', 'date_debut' => "$annee-01-01",
        'date_fin' => "$annee-12-31", 'cout_total' => '250 000 000', 'direction_id' => $this->m->direction->id])->assertOk();
    $projet = Tenant::pour($this->m->org->id, fn () => M\Projet::where('code', 'PIP-RES')->firstOrFail());
    $reponse->assertJson(['redirection' => route('projets.show', $projet)]);
    expect($projet->cout_total)->toBe('250000000.00')->and($projet->statut)->toBe('en_cours')
        ->and(M\JournalAudit::where('action', 'creation')->where('objet_type', 'Projet')->where('user_id', $compta->id)->exists())->toBeTrue();

    $ptba = $this->m->ptba();
    $this->ptbas->modifier($ptba, donneesPtba($ptba, $projet->id), $compta);
    Tenant::oublier();
    $this->actingAs($compta)->get('/projets')->assertOk()->assertSee('PIP-RES')->assertSee('100 000 000');
    $this->actingAs($compta)->get("/projets/{$projet->id}")->assertOk()->assertSee('PTBA-1')->assertSee('150 000 000'); // reste à programmer
    $this->actingAs($compta)->get("/projets/{$projet->id}/modifier")->assertOk();
    $this->actingAs($compta)->get('/projets/creer')->assertOk();
    $this->actingAs($compta)->get('/ptbas?projet_id=hors')->assertOk()->assertDontSee('PTBA-1');
    $this->actingAs($compta)->get("/ptbas?projet_id={$projet->id}")->assertOk()->assertSee('PTBA-1');
});

it('renvoie les erreurs de saisie en 422 sous les champs et refuse un code déjà pris', function () {
    projet($this->m, 'PIP-1');
    Tenant::oublier();
    $this->actingAs($this->m->u['compta'])->postJson('/projets', ['code' => 'PIP-1', 'intitule' => '', 'date_debut' => '2026-05-01', 'date_fin' => '2026-01-01', 'cout_total' => '1'])
        ->assertStatus(422)->assertJsonValidationErrors(['code', 'intitule', 'date_fin']);
    refuse(fn () => projet($this->m, 'PIP-2', '0'), 'strictement positif');

    // Le même code reste libre dans une autre organisation.
    $autre = Monde::creer();
    expect(projet($autre, 'PIP-1')->exists)->toBeTrue();
});

it('admet un seul PTBA par projet et par exercice, et plusieurs PTBA hors projet', function () {
    $projet = projet($this->m);
    $u = $this->m->u['compta'];
    $p1 = $this->m->ptba('PTBA-1', '100000000');
    $p2 = $this->m->ptba('PTBA-2', '100000000');
    expect($p1->projet_id)->toBeNull()->and($p2->projet_id)->toBeNull(); // deux PTBA hors projet sur le même exercice

    $this->ptbas->modifier($p1, donneesPtba($p1, $projet->id), $u);
    refuse(fn () => $this->ptbas->modifier($p2, donneesPtba($p2, $projet->id), $u), 'déjà un PTBA pour cet exercice');
    refuse(fn () => $this->ptbas->creer(['exercice_id' => $this->m->exercice->id, 'direction_id' => $this->m->direction->id, 'responsable_id' => $u->id,
        'code' => 'PTBA-3', 'intitule' => 'Doublon', 'projet_id' => $projet->id], $u), 'déjà un PTBA pour cet exercice');

    // Exercice suivant : un second PTBA du même projet est admis.
    $suivant = exerciceSuivant($this->m);
    $p4 = $this->ptbas->creer(['exercice_id' => $suivant->id, 'direction_id' => $this->m->direction->id, 'responsable_id' => $u->id,
        'code' => 'PTBA-4', 'intitule' => 'Année 2', 'projet_id' => $projet->id], $u);
    expect($p4->projet_id)->toBe($projet->id)->and($projet->ptbas()->count())->toBe(2);
});

it('bloque tout dépassement du coût total du projet (rattachement, budget, import)', function () {
    $u = $this->m->u['compta'];
    $petit = projet($this->m, 'PIP-PETIT', '90000000');
    $p1 = $this->m->ptba('PTBA-1', '100000000');
    refuse(fn () => $this->ptbas->modifier($p1, donneesPtba($p1, $petit->id), $u), 'Coût total du projet PIP-PETIT dépassé');
    expect($p1->fresh()->projet_id)->toBeNull();

    // 100 M programmés sur 150 M : un second exercice à 60 M dépasserait le coût total.
    $projet = projet($this->m, 'PIP-1', '150000000');
    $this->ptbas->modifier($p1, donneesPtba($p1, $projet->id), $u);
    $p2 = $this->ptbas->creer(['exercice_id' => exerciceSuivant($this->m)->id, 'direction_id' => $this->m->direction->id, 'responsable_id' => $u->id,
        'code' => 'PTBA-2', 'intitule' => 'Année 2', 'projet_id' => $projet->id], $u);
    $structure = app(StructurePtbaService::class);
    $etat = $this->m->sources['ETAT']->id;
    refuse(fn () => $structure->definirBudget($p2->versionCourante(), '60000000', [$etat => '60000000'], $u), 'Coût total du projet PIP-1 dépassé');
    expect($p2->versionCourante()->fresh()->budget_total)->toBe('0.00');
    $structure->definirBudget($p2->versionCourante(), '50000000', [$etat => '50000000'], $u);
    expect($projet->budgetProgramme())->toBe('150000000.00');

    // Le coût total ne descend pas sous le budget programmé.
    $donnees = ['code' => 'PIP-1', 'intitule' => 'Projet', 'date_debut' => $projet->date_debut->toDateString(), 'date_fin' => $projet->date_fin->toDateString()];
    refuse(fn () => $this->service->enregistrer($donnees + ['cout_total' => '149999999'], $u, $projet), 'ne peut pas descendre sous le budget déjà programmé');
    $this->service->enregistrer($donnees + ['cout_total' => '200000000'], $u, $projet);
    expect($projet->fresh()->cout_total)->toBe('200000000.00');
});

it('refuse un exercice hors de la période du projet et tout rattachement à un projet clôturé', function () {
    $u = $this->m->u['compta'];
    $a = $this->m->exercice->annee;
    $futur = projet($this->m, 'PIP-FUTUR', '500000000', ['date_debut' => ($a + 1).'-01-01', 'date_fin' => ($a + 2).'-12-31']);
    $ptba = $this->m->ptba();
    refuse(fn () => $this->ptbas->modifier($ptba, donneesPtba($ptba, $futur->id), $u), 'hors de la période du projet');

    // La période d'un projet ne se resserre pas en laissant un PTBA dehors.
    $projet = projet($this->m);
    $this->ptbas->modifier($ptba, donneesPtba($ptba, $projet->id), $u);
    refuse(fn () => $this->service->enregistrer(['code' => 'PIP-1', 'intitule' => 'P', 'date_debut' => ($a + 1).'-01-01', 'date_fin' => ($a + 1).'-12-31',
        'cout_total' => '150000000'], $u, $projet), 'sortirait de la période du projet');

    // Clôture motivée en AJAX : plus de modification ni de rattachement ; la réouverture est motivée aussi.
    Tenant::oublier();
    $this->actingAs($u)->postJson("/projets/{$futur->id}/statut", ['statut' => 'cloture', 'motif' => 'ok'])->assertStatus(422)->assertJsonValidationErrors('motif');
    $this->actingAs($u)->postJson("/projets/{$futur->id}/statut", ['statut' => 'cloture', 'motif' => 'Financement achevé'])->assertOk();
    $this->m->activer();
    $futur->refresh();
    expect($futur->statut)->toBe('cloture')->and($futur->motif_statut)->toBe('Financement achevé')
        ->and(M\JournalAudit::where('objet_type', 'Projet')->where('objet_id', $futur->id)->where('action', 'changement_statut')->latest('id')->first()->apres)
        ->toMatchArray(['statut' => 'cloture', 'motif_statut' => 'Financement achevé']);
    refuse(fn () => $this->service->enregistrer(['code' => 'PIP-FUTUR', 'intitule' => 'P', 'date_debut' => ($a - 1).'-01-01', 'date_fin' => ($a + 2).'-12-31',
        'cout_total' => '500000000'], $u, $futur), 'clôturé');
    $p2 = $this->m->ptba('PTBA-2');
    refuse(fn () => $this->ptbas->modifier($p2, donneesPtba($p2, $futur->id), $u), 'clôturé');
    Tenant::oublier();
    $this->actingAs($u)->get("/projets/{$futur->id}/modifier")->assertForbidden();
    $this->actingAs($u)->postJson("/projets/{$futur->id}/statut", ['statut' => 'en_cours', 'motif' => 'Avenant signé'])->assertOk();
});

it('isole les projets par organisation et réserve la saisie au profil autorisé', function () {
    $projet = projet($this->m);
    $autre = Monde::creer();
    $ptbaAutre = $autre->ptba();
    Tenant::oublier();

    // Une autre organisation ne voit ni ne modifie le projet, et n'y rattache pas son PTBA.
    $this->actingAs($autre->u['admin'])->get("/projets/{$projet->id}")->assertNotFound();
    $this->actingAs($autre->u['admin'])->putJson("/projets/{$projet->id}", ['code' => 'X'])->assertNotFound();
    $this->actingAs($autre->u['compta'])->putJson("/ptbas/{$ptbaAutre->id}", donneesPtba($ptbaAutre, $projet->id))
        ->assertStatus(422)->assertJsonValidationErrors('projet_id');
    $this->actingAs($autre->u['compta'])->get('/projets')->assertOk()->assertDontSee('PIP-1');
    expect($ptbaAutre->fresh()->projet_id)->toBeNull();

    // Le directeur consulte sans saisir.
    $directeur = $this->m->u['directeur'];
    $this->actingAs($directeur)->get('/projets')->assertOk()->assertSee('PIP-1')->assertDontSee('Nouveau projet');
    $this->actingAs($directeur)->get("/projets/{$projet->id}")->assertOk()->assertDontSee('Clôturer');
    $this->actingAs($directeur)->get('/projets/creer')->assertForbidden();
    $this->actingAs($directeur)->postJson("/projets/{$projet->id}/statut", ['statut' => 'cloture', 'motif' => 'Tentative'])->assertForbidden();
    refuse(fn () => $this->service->changerStatut($projet, 'cloture', 'Tentative', $directeur));
});
