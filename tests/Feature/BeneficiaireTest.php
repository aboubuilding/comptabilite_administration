<?php

use App\Models as M;
use App\Services\Execution\DepenseService;
use App\Services\Reporting\EtatsService;
use App\Services\Reporting\SituationService;
use App\Support\Argent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Monde;

/*
 * Lot 9 : fournisseurs et bénéficiaires. Un tiers est un fournisseur, un bénéficiaire enregistré ou un libellé libre ;
 * jamais deux à la fois. Fiche et état « Paiements par fournisseur et bénéficiaire » retombent sur les mêmes totaux.
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba();
    $this->benef = M\Beneficiaire::create(['code' => 'B1', 'nom' => 'Association des femmes', 'type' => 'association']);
});

it('crée un bénéficiaire par l\'administrateur, sans doublon de code ni de nom dans l\'organisation', function () {
    $this->actingAs($this->m->u['admin']);
    $this->postJson('/referentiels/beneficiaires', ['code' => 'B2', 'nom' => 'Délégation du Nord', 'type' => 'partenaire', 'actif' => '1'])->assertOk();
    $this->postJson('/referentiels/beneficiaires', ['code' => 'B2', 'nom' => 'Autre', 'type' => 'agent', 'actif' => '1'])->assertStatus(422)->assertJsonValidationErrors('code');
    $this->postJson('/referentiels/beneficiaires', ['code' => 'B3', 'nom' => 'association des FEMMES', 'type' => 'agent', 'actif' => '1'])->assertStatus(422)->assertJsonValidationErrors('nom');
    $this->postJson('/referentiels/beneficiaires', ['code' => 'B4', 'nom' => 'X', 'type' => 'inconnu', 'actif' => '1'])->assertStatus(422)->assertJsonValidationErrors('type');
    // Le directeur consulte, mais ne gère pas.
    $this->actingAs($this->m->u['directeur']);
    $this->get('/referentiels/beneficiaires')->assertOk()->assertSee('Association des femmes');
    $this->postJson('/referentiels/beneficiaires', ['code' => 'B9', 'nom' => 'Interdit', 'type' => 'agent', 'actif' => '1'])->assertForbidden();
    // La même dénomination existe librement dans une autre organisation.
    $autre = Monde::creer();
    expect(fn () => M\Beneficiaire::create(['code' => 'B1', 'nom' => 'Association des femmes', 'type' => 'association']))->not->toThrow(QueryException::class);
    $autre->activer();
    expect(fn () => DB::table('beneficiaires')->insert(['organisation_id' => $autre->org->id, 'code' => 'B1', 'nom' => 'Dupliqué', 'type' => 'agent', 'created_at' => now(), 'updated_at' => now()]))->toThrow(QueryException::class);
});

it('lance une dépense au nom d\'un bénéficiaire enregistré, dont le nom est conservé sur la dépense', function () {
    $op = $this->m->depense($this->ptba, '2000000', ['fournisseur_id' => null, 'beneficiaire_id' => $this->benef->id]);
    expect($op->beneficiaire_id)->toBe($this->benef->id)->and($op->fournisseur_id)->toBeNull()->and($op->beneficiaire)->toBe('Association des femmes');
    // Renommer le bénéficiaire ne réécrit pas l'historique de la dépense.
    $this->benef->update(['nom' => 'Association des femmes de Kara']);
    expect($op->fresh()->beneficiaire)->toBe('Association des femmes');
    // Les informations d'une dépense rattachée à un bénéficiaire enregistré ne changent pas son nom.
    app(DepenseService::class)->modifierInformations($op, ['objet' => 'Nouvel objet', 'beneficiaire' => 'Quelqu\'un d\'autre'], $this->m->u['compta']);
    expect($op->fresh()->beneficiaire)->toBe('Association des femmes')->and($op->fresh()->objet)->toBe('Nouvel objet');
});

it('refuse les tiers incohérents : deux à la fois ou inactif ; sans tiers, une dépense du PTBA reste « Non précisé »', function () {
    expect(fn () => $this->m->depense($this->ptba, '1000000', ['beneficiaire_id' => $this->benef->id]))->toThrow(RuntimeException::class, 'pas les deux')
        ->and($this->m->depense($this->ptba, '1000000', ['fournisseur_id' => null, 'beneficiaire' => ''])->beneficiaire)->toBe('Non précisé');
    $this->benef->update(['actif' => false]);
    expect(fn () => $this->m->depense($this->ptba, '1000000', ['fournisseur_id' => null, 'beneficiaire_id' => $this->benef->id]))->toThrow(RuntimeException::class, 'inactif');
    // Un bénéficiaire d'une autre organisation est introuvable.
    $autre = Monde::creer();
    $etranger = M\Beneficiaire::create(['code' => 'E1', 'nom' => 'Étranger', 'type' => 'agent']);
    $this->m->activer();
    expect(fn () => $this->m->depense($this->ptba, '1000000', ['fournisseur_id' => null, 'beneficiaire_id' => $etranger->id]))->toThrow(ModelNotFoundException::class);
    $this->actingAs($this->m->u['compta']);
    $this->postJson('/depenses', ['ligne_budgetaire_id' => $this->m->ligne($this->ptba)->id, 'source_id' => $this->m->sources['ETAT']->id, 'objet' => 'Test', 'beneficiaire_id' => $etranger->id,
        'montant' => '1000', 'date_evenement' => $this->m->jour('02-01')])->assertStatus(422)->assertJsonValidationErrors('beneficiaire_id');
    expect($autre)->not->toBeNull();
});

it('montre la fiche du bénéficiaire avec ses dépenses et ses montants, et la refuse à une autre organisation', function () {
    $op = $this->m->depense($this->ptba, '2000000', ['fournisseur_id' => null, 'beneficiaire_id' => $this->benef->id]);
    $this->m->saisir($op, 'engagement', '2000000');
    $this->m->payer($op, '500000');
    $this->actingAs($this->m->u['directeur']);
    $page = $this->get("/beneficiaires/{$this->benef->id}")->assertOk()->assertSee('Association des femmes')->assertSee($op->reference)->assertSee('depenses-beneficiaire', false);
    $this->m->activer();
    $this->get("/depenses/{$op->id}")->assertOk()->assertSee("/beneficiaires/{$this->benef->id}", false);
    $autre = Monde::creer();
    $this->actingAs($autre->u['admin']);
    $this->get("/beneficiaires/{$this->benef->id}")->assertNotFound();
});

it('totalise les paiements par tiers comme la situation : fournisseur, bénéficiaire enregistré, texte libre', function () {
    $this->m->depensePayee($this->ptba, '3000000');                                                                  // fournisseur F1
    $b = $this->m->depense($this->ptba, '2000000', ['fournisseur_id' => null, 'beneficiaire_id' => $this->benef->id]);
    $this->m->saisir($b, 'engagement', '2000000');
    $this->m->payer($b, '500000');
    $l = $this->m->depense($this->ptba, '1000000', ['fournisseur_id' => null, 'beneficiaire' => 'Chef de village']);
    $this->m->saisir($l, 'engagement', '1000000');
    $l2 = $this->m->depense($this->ptba, '400000', ['fournisseur_id' => null, 'beneficiaire' => '  chef de VILLAGE ']);   // même libellé, autre casse
    $this->m->saisir($l2, 'engagement', '400000');

    $etat = app(EtatsService::class)->construire('tiers', ['exercice_id' => null]);
    $lignes = collect($etat->lignes)->keyBy(fn ($r) => $r[0].'|'.mb_strtolower(trim($r[1])));
    expect($etat->lignes)->toHaveCount(3)
        ->and($lignes['Fournisseur|fournisseur 1'])->toMatchArray([0 => 'Fournisseur', 2 => 1, 3 => '3000000.00', 5 => '3000000.00', 6 => '0.00'])
        ->and($lignes['Bénéficiaire enregistré|association des femmes'])->toMatchArray([2 => 1, 3 => '2000000.00', 5 => '500000.00', 6 => '1500000.00'])
        ->and($lignes['Texte libre|chef de village'])->toMatchArray([2 => 2, 3 => '1400000.00', 5 => '0.00']);
    // Le total de l'état est celui de la situation.
    $situation = app(SituationService::class)->totaux(app(SituationService::class)->lignes([]));
    expect($etat->totaux[3])->toBe($situation['engage'])->and($etat->totaux[5])->toBe($situation['paye'])->and($etat->totaux[2])->toBe(4);

    $this->actingAs($this->m->u['directeur']);
    $this->get('/etats/tiers?exercice_id=tous')->assertOk()->assertSee('Chef de village')->assertSee('TOTAL');
    $this->m->activer();
    foreach (['xlsx', 'pdf'] as $format) {
        $this->get("/etats/tiers?exercice_id=tous&format=$format")->assertOk();
        $this->m->activer();
    }
    expect(Argent::cmp($etat->totaux[3], '0'))->toBe(1);
});
