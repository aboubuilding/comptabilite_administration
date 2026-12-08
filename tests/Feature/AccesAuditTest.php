<?php

use App\Models as M;
use App\Support\Audit\Journal;
use App\Support\Tenancy\Tenant;
use Tests\Support\Monde;

/* Lot 1 : administrateur général, isolation, Policies, journal « qui a fait quoi et quand », AJAX. */

beforeEach(function () {
    $this->a = Monde::creer();
    $this->b = Monde::creer();
    Tenant::oublier();
});

function role(string $code): int
{
    return M\Role::where('code', $code)->value('id');
}

it('journalise chaque écriture avec l\'utilisateur, l\'organisation, la route et l\'IP', function () {
    $admin = $this->a->u['admin'];
    $this->actingAs($admin)->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
        ->post('/administration/utilisateurs', ['name' => 'Nouvel agent', 'email' => 'agent@a.tg', 'password' => 'Secret@12345', 'actif' => 1,
            'role_id' => Tenant::pour($this->a->org->id, fn () => role('comptable'))])->assertRedirect('/administration/utilisateurs');
    $entree = M\JournalAudit::where('action', 'creation')->where('objet_type', 'User')->where('objet_libelle', 'agent@a.tg')->firstOrFail();
    expect($entree->user_id)->toBe($admin->id)->and($entree->organisation_id)->toBe($this->a->org->id)
        ->and($entree->ip)->toBe('10.1.2.3')->and($entree->route)->toBe('admin.utilisateurs.store')->and($entree->methode)->toBe('POST')
        ->and($entree->par_administrateur_general)->toBeFalse()
        ->and($entree->apres['password'])->toBe('•••• (masqué)');
});

it('note une action refusée qui n\'a modifié aucune donnée', function () {
    $directeur = $this->a->u['directeur']; // consultation seule
    $this->actingAs($directeur)->post('/administration/utilisateurs', ['name' => 'X'])->assertForbidden();
    $entree = M\JournalAudit::where('action', 'acces_refuse')->where('user_id', $directeur->id)->firstOrFail();
    expect($entree->apres['resultat'])->toBe('refusé (droits)')->and($entree->route)->toBe('admin.utilisateurs.store');
});

it('journalise les exports et téléchargements', function () {
    $ptba = Tenant::pour($this->a->org->id, fn () => $this->a->ptba());
    Tenant::oublier();
    $this->actingAs($this->a->u['compta'])->get("/ptbas/{$ptba->id}/excel")->assertOk();
    expect(M\JournalAudit::where('user_id', $this->a->u['compta']->id)->where('route', 'ptbas.excel')->whereIn('action', ['export'])->count())->toBe(1);
});

it('refuse à une organisation les comptes et la fiche d\'une autre (Policies)', function () {
    $etranger = $this->b->u['compta'];
    $admin = $this->a->u['admin'];
    $this->actingAs($admin)->get("/administration/utilisateurs/{$etranger->id}/modifier")->assertNotFound();
    $this->actingAs($admin)->put("/administration/utilisateurs/{$etranger->id}", ['name' => 'Piraté', 'email' => $etranger->email, 'role_id' => 1])->assertNotFound();
    expect($etranger->fresh()->name)->not->toBe('Piraté');

    // Un compte sans « utilisateurs.gerer » ne voit pas la liste ; un compte d'organisation n'ouvre pas la plateforme.
    $this->actingAs($this->a->u['compta'])->get('/administration/utilisateurs')->assertForbidden();
    $this->actingAs($admin)->get('/plateforme/journal')->assertForbidden();
    $this->actingAs($admin)->post("/plateforme/organisations/{$this->b->org->id}/entrer")->assertForbidden();
});

it('laisse l\'administrateur général agir dans chaque organisation, et le journal le dit', function () {
    $super = $this->a->u['super'];
    $this->actingAs($super)->post("/plateforme/organisations/{$this->a->org->id}/entrer")->assertRedirect('/tableau-de-bord');
    $this->get('/administration/utilisateurs')->assertOk()->assertSee($this->a->u['compta']->email)->assertDontSee($this->b->u['compta']->email);

    $cible = $this->a->u['compta'];
    $this->put("/administration/utilisateurs/{$cible->id}", ['name' => 'Comptable renommé', 'email' => $cible->email, 'actif' => 1,
        'role_id' => Tenant::pour($this->a->org->id, fn () => role('comptable'))])->assertRedirect('/administration/utilisateurs');
    expect($cible->fresh()->name)->toBe('Comptable renommé');
    $entree = M\JournalAudit::where('objet_type', 'User')->where('objet_id', $cible->id)->where('action', 'modification')->latest('id')->firstOrFail();
    expect($entree->par_administrateur_general)->toBeTrue()->and($entree->user_id)->toBe($super->id)->and($entree->organisation_id)->toBe($this->a->org->id)
        ->and($entree->avant['name'])->not->toBe('Comptable renommé')->and($entree->apres['name'])->toBe('Comptable renommé');

    // Organisation en attente : on n'y entre pas.
    $this->b->org->update(['statut' => 'en_attente']);
    $this->post("/plateforme/organisations/{$this->b->org->id}/entrer")->assertForbidden();
});

it('filtre le journal de la plateforme par organisation, utilisateur et administrateur général', function () {
    $super = $this->a->u['super'];
    $this->actingAs($super)->post("/plateforme/organisations/{$this->a->org->id}/entrer");
    $this->delete('/plateforme/organisation-active');

    $this->get('/plateforme/journal?organisation_id='.$this->a->org->id.'&administrateur_general=1')->assertOk()
        ->assertSee('entree organisation')->assertSee('administrateur général');
    $this->get('/plateforme/journal?organisation_id='.$this->b->org->id.'&administrateur_general=1')->assertOk()->assertDontSee('entree organisation');
    $this->get('/plateforme/journal?user_id='.$this->a->u['admin']->id.'&date_du='.now()->toDateString().'&date_au='.now()->toDateString())->assertOk();
});

it('limite le journal d\'une organisation à ses propres entrées', function () {
    Tenant::pour($this->b->org->id, fn () => Journal::tracer('requete', null, null, ['resultat' => 'TRACE-B']));
    Tenant::oublier();
    $this->actingAs($this->a->u['admin'])->get('/audit')->assertOk()->assertDontSee('TRACE-B');
});

it('répond en JSON aux formulaires AJAX : erreurs 422 par champ, ou adresse de redirection', function () {
    $admin = $this->a->u['admin'];
    $this->actingAs($admin)->postJson('/administration/utilisateurs', ['name' => '', 'email' => 'pas-un-courriel'])
        ->assertStatus(422)->assertJsonValidationErrors(['name', 'email', 'password', 'role_id']);

    $this->actingAs($admin)->postJson('/administration/utilisateurs', ['name' => 'Agent AJAX', 'email' => 'ajax@a.tg', 'password' => 'Secret@12345', 'actif' => 1,
        'role_id' => Tenant::pour($this->a->org->id, fn () => role('directeur'))])
        ->assertOk()->assertJson(['message' => 'Utilisateur créé.', 'redirection' => route('admin.utilisateurs.index')]);

    // Règle métier refusée : 422 avec le message, sans redirection.
    $this->actingAs($admin)->putJson("/administration/utilisateurs/{$admin->id}", ['name' => 'Admin', 'email' => $admin->email, 'actif' => 0,
        'role_id' => Tenant::pour($this->a->org->id, fn () => role('administrateur'))])
        ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'ne peut pas être désactivé'));
});
