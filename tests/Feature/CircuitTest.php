<?php

use App\Models as M;
use App\Services\Circuits\CircuitService;
use App\Support\Tenancy\Tenant;
use Tests\Support\Monde;

/*
 * Lot 5 : circuits de la dépense, paramétrables et versionnés. Une version publiée ne change plus ; publier un
 * brouillon retire la précédente ; un seul circuit actif par portée ; « Décaissement » unique et en dernier.
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->service = app(CircuitService::class);
});

function phasesDe(M\CircuitVersion $v): array
{
    return $v->phases()->get()->map(fn ($p) => [$p->libelle, $p->type, $p->validation_requise])->all();
}

it('donne à chaque organisation ses circuits par défaut, publiés et sans validation', function () {
    $defaut = M\Circuit::where('code', 'DEFAUT')->firstOrFail();
    expect(M\Circuit::orderBy('code')->pluck('code')->all())->toBe(['DEFAUT', 'HISTORIQUE', 'HORS-PIP'])
        ->and($defaut->actif)->toBeTrue()->and($defaut->portee)->toBe('ptba')
        ->and(phasesDe($defaut->versionPubliee()))->toBe([['Ordonnancement', 'ordonnancement', false], ['Engagement', 'engagement', false], ['Décaissement', 'decaissement', false]])
        ->and(phasesDe(M\Circuit::where('code', 'HISTORIQUE')->first()->versionPubliee()))->toBe([['Engagement', 'engagement', false], ['Mandatement', 'ordonnancement', false], ['Décaissement', 'decaissement', false]])
        ->and(M\Circuit::where('code', 'HISTORIQUE')->value('actif'))->toBeFalse()
        ->and(M\Circuit::where('portee', 'hors_pip')->where('actif', true)->pluck('code')->all())->toBe(['HORS-PIP']);
});

it('crée, compose, publie et active un circuit en AJAX ; une nouvelle version remplace la précédente à sa publication', function () {
    $admin = $this->m->u['admin'];
    $this->actingAs($admin);
    // Après chaque requête, le contexte de l'organisation est rétabli pour les vérifications.
    $api = function (string $verbe, string $url, array $donnees = []) {
        $r = $this->{$verbe.'Json'}($url, $donnees)->assertOk();
        $this->m->activer();

        return $r;
    };
    $api('post', '/circuits', ['code' => 'VISA', 'libelle' => 'Circuit avec visa', 'portee' => 'ptba'])->assertJsonPath('message', fn ($m) => str_contains($m, 'Circuit créé'));
    $circuit = M\Circuit::where('code', 'VISA')->firstOrFail();
    $v1 = $circuit->brouillon();
    expect($circuit->actif)->toBeFalse()->and(phasesDe($v1))->toBe([['Décaissement', 'decaissement', false]]);

    // Les phases ajoutées se placent avant le décaissement.
    $api('post', "/circuits/{$circuit->id}/versions/{$v1->id}/phases", ['libelle' => 'Engagement', 'type' => 'engagement']);
    $api('post', "/circuits/{$circuit->id}/versions/{$v1->id}/phases", ['libelle' => 'Visa du contrôleur', 'type' => 'autre', 'validation_requise' => '1', 'pieces_requises' => ['justificatif', 'facture']]);
    $visa = $v1->phases()->where('type', 'autre')->first();
    $api('post', "/circuits/{$circuit->id}/phases/{$visa->id}/deplacer", ['sens' => 'haut']);
    expect(phasesDe($v1))->toBe([['Visa du contrôleur', 'autre', true], ['Engagement', 'engagement', false], ['Décaissement', 'decaissement', false]])
        ->and($visa->fresh()->pieces_requises)->toBe(['justificatif', 'facture']);

    $api('post', "/circuits/{$circuit->id}/versions/{$v1->id}/publier");
    $api('post', "/circuits/{$circuit->id}/activer");
    expect($v1->fresh()->statut)->toBe('publiee')->and($v1->fresh()->publiee_par)->toBe($admin->id)
        ->and($circuit->fresh()->actif)->toBeTrue()->and(M\Circuit::where('code', 'DEFAUT')->value('actif'))->toBeFalse();

    // Version 2 : copie de la version publiée ; la v1 reste en vigueur jusqu'à la publication de la v2.
    $api('post', "/circuits/{$circuit->id}/versions");
    $v2 = $circuit->fresh()->brouillon();
    expect($v2->numero)->toBe(2)->and(phasesDe($v2))->toBe(phasesDe($v1))->and($circuit->fresh()->versionPubliee()->id)->toBe($v1->id);
    $api('delete', "/circuits/{$circuit->id}/phases/".$v2->phases()->where('type', 'autre')->value('id'));
    $api('post', "/circuits/{$circuit->id}/versions/{$v2->id}/publier");
    expect($v1->fresh()->statut)->toBe('retiree')->and($v1->fresh()->retiree_le)->not->toBeNull()
        ->and(phasesDe($v1))->toHaveCount(3) // la version retirée garde ses phases
        ->and(phasesDe($v2))->toBe([['Engagement', 'engagement', false], ['Décaissement', 'decaissement', false]])
        ->and($v2->phases()->pluck('ordre')->all())->toBe([1, 2]);

    // Chaque action est journalisée.
    expect(M\JournalAudit::where('objet_type', 'CircuitVersion')->where('objet_id', $v2->id)->exists())->toBeTrue();
});

it('refuse de modifier une version publiée et de publier un circuit mal formé', function () {
    $admin = $this->m->u['admin'];
    $defaut = M\Circuit::where('code', 'DEFAUT')->first();
    $publiee = $defaut->versionPubliee();
    $phase = $publiee->phases()->first();
    refuse(fn () => $this->service->modifierPhase($phase, ['libelle' => 'X', 'type' => 'ordonnancement'], $admin), 'ne se modifie plus');
    refuse(fn () => $this->service->ajouterPhase($publiee, ['libelle' => 'X', 'type' => 'autre'], $admin), 'ne se modifie plus');
    refuse(fn () => $this->service->retirerPhase($phase, $admin), 'ne se modifie plus');
    refuse(fn () => $this->service->publier($publiee, $admin), 'ne se modifie plus');

    $brouillon = $this->service->nouvelleVersion($defaut, $admin);
    refuse(fn () => $this->service->nouvelleVersion($defaut, $admin), 'brouillon existe déjà');
    refuse(fn () => $this->service->ajouterPhase($brouillon, ['libelle' => 'Second engagement', 'type' => 'engagement'], $admin), 'une seule par circuit');
    // Décaissement déplacé avant l'engagement : publication refusée.
    $decaissement = $brouillon->phases()->where('type', 'decaissement')->first();
    $this->service->deplacerPhase($decaissement, 'haut', $admin);
    refuse(fn () => $this->service->publier($brouillon, $admin), 'doit être la dernière');
    // Sans décaissement : publication refusée.
    $this->service->retirerPhase($decaissement->fresh(), $admin);
    refuse(fn () => $this->service->publier($brouillon, $admin), 'exactement une phase « Décaissement »');
    expect($defaut->versionPubliee()->id)->toBe($publiee->id);

    // Un circuit jamais publié ne s'active pas ; sa seule version ne s'abandonne pas.
    $nouveau = $this->service->creer(['code' => 'N', 'libelle' => 'Nouveau', 'portee' => 'hors_pip'], $admin);
    refuse(fn () => $this->service->activer($nouveau, $admin), 'Publiez d\'abord');
    refuse(fn () => $this->service->abandonner($nouveau->brouillon(), $admin), 'seule version');
    refuse(fn () => $this->service->creer(['code' => 'N', 'libelle' => 'Doublon', 'portee' => 'ptba'], $admin), 'déjà utilisé');
    // Abandon d'un brouillon de version 2 : la version publiée reste.
    $this->service->abandonner($brouillon, $admin);
    expect($defaut->fresh()->brouillon())->toBeNull()->and($defaut->versionPubliee()->id)->toBe($publiee->id);
});

it('réserve le paramétrage à l\'administrateur : le comptable et le directeur consultent seulement', function () {
    $defaut = M\Circuit::where('code', 'DEFAUT')->first();
    foreach (['compta', 'directeur'] as $profil) {
        $u = $this->m->u[$profil];
        $this->actingAs($u)->get('/circuits')->assertOk()->assertSee('Circuit par défaut')->assertDontSee('Nouveau circuit');
        $this->actingAs($u)->get("/circuits/{$defaut->id}")->assertOk()->assertDontSee('Nouvelle version');
        $this->actingAs($u)->postJson('/circuits', ['code' => 'X', 'libelle' => 'X', 'portee' => 'ptba'])->assertForbidden();
        $this->actingAs($u)->postJson("/circuits/{$defaut->id}/versions")->assertForbidden();
        refuse(fn () => $this->service->nouvelleVersion($defaut, $u), '');
    }
    expect(Tenant::pour($this->m->org->id, fn () => M\CircuitVersion::where('circuit_id', $defaut->id)->count()))->toBe(1);
});

it('cloisonne les circuits par organisation', function () {
    $defaut = M\Circuit::where('code', 'DEFAUT')->first();
    $version = $defaut->versionPubliee();
    $autre = Monde::creer();
    $admin = $autre->u['admin'];
    $this->actingAs($admin)->get("/circuits/{$defaut->id}")->assertNotFound();
    $this->actingAs($admin)->postJson("/circuits/{$defaut->id}/versions")->assertNotFound();
    $this->actingAs($admin)->postJson("/circuits/{$defaut->id}/versions/{$version->id}/publier")->assertNotFound();
    // Chaque organisation ne voit que ses trois circuits.
    expect(Tenant::pour($autre->org->id, fn () => M\Circuit::count()))->toBe(3)
        ->and(Tenant::pour($this->m->org->id, fn () => M\Circuit::count()))->toBe(3)
        ->and(Tenant::pour($autre->org->id, fn () => M\Circuit::whereKey($defaut->id)->exists()))->toBeFalse();
});
