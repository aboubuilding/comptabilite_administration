<?php

use App\Models as M;
use App\Models\JournalAudit;
use App\Services\Circuits\CircuitService;
use App\Services\Execution\DepenseService;
use App\Services\Reporting\SituationService;
use App\Services\Reporting\SuiviService;
use App\Support\Argent;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Collection;
use Tests\Support\Monde;

/*
 * Lot 7 : suivi par activité et par source, consolidation PTBA → composante → activité, détail de chaque montant.
 * Un niveau est la somme de ses lignes, les taux sont calculés sur les cumuls, et le détail d'un montant retombe
 * exactement sur ce montant, pour tous les filtres.
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba(); // A1 : État 25 M, BM 35 M ; A2 : État 15 M, UE 15 M, PNUD 10 M
    $this->situation = app(SituationService::class);
    $this->suivi = app(SuiviService::class);

    // A1 / État : 10 M ordonnancés et engagés, décaissé 4 M + 2 M, puis le second paiement rectifié à 1 M (total 5 M).
    $this->op1 = $this->m->depense($this->ptba, '10000000');
    $this->m->saisir($this->op1, 'engagement', '10000000');
    $this->m->payer($this->op1, '4000000');
    $second = $this->m->payer($this->op1, '2000000');
    app(DepenseService::class)->corriger($second, 'rectification', ['montant' => '1000000', 'date_evenement' => $this->m->jour('04-02'), 'motif' => 'Montant réel'], $this->m->u['compta']);
    // A2 / UE : 15 M dépensés de bout en bout.
    $this->op2 = $this->m->depensePayee($this->ptba, '15000000', ['ligne_budgetaire_id' => $this->m->ligne($this->ptba, 'A2')->id, 'source_id' => $this->m->sources['UE']->id]);
    $this->m->activer();
});

if (! function_exists('reglerCircuit')) {
    /** Publie une version du circuit par défaut avec les réglages donnés par type de phase (voir DepenseTest). */
    function reglerCircuit(Monde $m, array $reglages): void
    {
        $m->activer();
        $s = app(CircuitService::class);
        $admin = $m->u['admin'];
        $v = $s->nouvelleVersion(M\Circuit::where('code', 'DEFAUT')->firstOrFail(), $admin);
        foreach ($v->phases()->get() as $p) {
            if (isset($reglages[$p->type])) {
                $s->modifierPhase($p, ['libelle' => $p->libelle, 'type' => $p->type] + $reglages[$p->type], $admin);
            }
        }
        $s->publier($v->fresh(), $admin);
    }
}

function lignesDe(array $filtres = []): Collection
{
    return app(SituationService::class)->lignes(['ptba_id' => test()->ptba->id] + $filtres);
}

/* ---------- Détail : retombe sur le montant ---------- */

it('retombe, pour chaque montant et chaque filtre, sur le total de la situation', function () {
    $filtresPossibles = [
        [], ['source_id' => $this->m->sources['ETAT']->id], ['source_id' => $this->m->sources['UE']->id],
        ['ligne_id' => $this->m->ligne($this->ptba, 'A1')->id], ['element_id' => $this->m->noeud($this->ptba, 'C1')->ptba_element_id],
        ['element_id' => $this->m->noeud($this->ptba, 'A2')->ptba_element_id, 'source_id' => $this->m->sources['UE']->id],
    ];
    foreach ($filtresPossibles as $f) {
        $filtres = ['ptba_id' => $this->ptba->id] + $f;
        $t = $this->situation->totaux($this->situation->lignes($filtres));
        foreach (['credit', 'engage', 'mandate', 'paye', 'disponible', 'attente'] as $mesure) {
            if ($mesure === 'attente') {
                expect($this->suivi->detail('attente', $filtres)['total'])->toBe($t['attente']);

                continue;
            }
            expect($this->suivi->detail($mesure, $filtres)['total'])->toBe($t[$mesure], "mesure $mesure, filtres ".json_encode($f));
        }
    }
    $t = $this->situation->totaux(lignesDe());
    expect($t['paye'])->toBe('20000000.00')->and($t['engage'])->toBe('25000000.00')->and($t['credit'])->toBe('100000000.00');
});

it('liste les saisies d\'un montant, rectifications comprises, avec leur devise et leur statut', function () {
    $d = $this->suivi->detail('paye', ['ptba_id' => $this->ptba->id, 'source_id' => $this->m->sources['ETAT']->id]);
    $lignes = $d['evenements']['page']->getCollection();
    // 4 M, 2 M et la rectification à -1 M : 5 M au total, chacune à sa date.
    expect($lignes->pluck('montant')->map(fn ($v) => Argent::str((string) $v))->all())->toBe(['4000000.00', '2000000.00', '-1000000.00'])
        ->and($d['total'])->toBe('5000000.00')
        ->and($lignes->pluck('nature')->all())->toBe(['realisation', 'realisation', 'rectification'])
        ->and($lignes->pluck('reference')->unique()->all())->toBe([$this->op1->reference])
        ->and($lignes->pluck('phase_libelle')->unique()->all())->toBe(['Décaissement']);
});

it('affiche à part les décaissements en attente de validation, sans les compter', function () {
    reglerCircuit($this->m, ['decaissement' => ['validation_requise' => true]]);
    $op = $this->m->depense($this->ptba, '5000000');
    $this->m->saisir($op, 'engagement', '5000000');
    $this->m->payer($op, '3000000');

    $t = $this->situation->totaux(lignesDe());
    expect($t['paye'])->toBe('20000000.00')            // inchangé : la saisie ne compte pas
        ->and($t['attente'])->toBe('3000000.00')
        ->and($this->suivi->detail('attente', ['ptba_id' => $this->ptba->id])['total'])->toBe('3000000.00')
        ->and($this->suivi->detail('paye', ['ptba_id' => $this->ptba->id])['total'])->toBe('20000000.00');

    $this->actingAs($this->m->u['admin']);
    $this->get('/situation?exercice_id=tous&ptba_id='.$this->ptba->id)->assertOk()->assertSee('En attente');
    $this->m->activer();
    $page = $this->get('/situation/detail?mesure=attente&exercice_id=tous&ptba_id='.$this->ptba->id)->assertOk();
    $page->assertSee($op->reference)->assertSee('En attente de validation')->assertDontSee($this->op1->reference);
});

it('détaille le disponible : crédits moins décaissé', function () {
    $d = $this->suivi->detail('disponible', ['ptba_id' => $this->ptba->id]);
    expect($d['credits']['total'])->toBe('100000000.00')->and($d['evenements']['total'])->toBe('20000000.00')->and($d['total'])->toBe('80000000.00');
});

/* ---------- Activité × source ---------- */

it('croise chaque activité avec ses sources : lignes et colonnes ont la même somme', function () {
    $c = $this->suivi->croise(lignesDe());
    $parLibelle = collect($c['lignes'])->keyBy('libelle');
    $a1 = $parLibelle->first(fn ($r, $k) => str_contains($k, 'A1'));
    $a2 = $parLibelle->first(fn ($r, $k) => str_contains($k, 'A2'));
    $etat = $this->m->sources['ETAT']->id;
    $bm = $this->m->sources['BM']->id;
    $ue = $this->m->sources['UE']->id;

    expect($a1['par_source'][$etat]['paye'])->toBe('5000000.00')->and($a1['par_source'][$bm]['credit'])->toBe('35000000.00')->and($a1['par_source'][$etat]['disponible'])->toBe('20000000.00')
        ->and($a2['par_source'][$ue]['paye'])->toBe('15000000.00')->and($a2['par_source'][$ue]['disponible'])->toBe('0.00');
    foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $m) {
        // Somme des lignes = somme des colonnes = total.
        expect(Argent::somme(collect($c['lignes'])->pluck("totaux.$m")))->toBe($c['totaux'][$m])
            ->and(Argent::somme(collect($c['par_source'])->pluck($m)))->toBe($c['totaux'][$m]);
        foreach ($c['lignes'] as $r) {
            expect(Argent::somme(collect($r['par_source'])->pluck($m)))->toBe($r['totaux'][$m]);
        }
    }
    $this->actingAs($this->m->u['admin']);
    $this->get('/situation/activites-sources?exercice_id=tous&ptba_id='.$this->ptba->id)->assertOk()->assertSee('Activité 1')->assertSee('ETAT')->assertSee('detail-paye', false);
});

/* ---------- Consolidation ---------- */

it('consolide PTBA, composante, activité : chaque niveau est la somme de ses enfants, taux sur les cumuls', function () {
    $arbre = $this->suivi->arbre(lignesDe());
    expect($arbre)->toHaveCount(1)->and($arbre[0]['type'])->toBe('ptba')->and($arbre[0]['enfants'])->toHaveCount(1);
    $c1 = $arbre[0]['enfants'][0];
    expect($c1['type'])->toBe('composante')->and(collect($c1['enfants'])->pluck('type')->all())->toBe(['activite', 'activite']);

    $verifier = function (array $n) use (&$verifier) {
        if ($n['enfants']) {
            foreach (['credit', 'engage', 'mandate', 'paye'] as $m) {
                expect(Argent::somme(collect($n['enfants'])->pluck("totaux.$m")))->toBe($n['totaux'][$m], "{$n['libelle']} : $m");
            }
        }
        array_map($verifier, $n['enfants']);
    };
    $verifier($arbre[0]);

    // A1 : 5 M / 60 M ; A2 : 15 M / 40 M. Le taux de la composante est 20 M / 100 M, non la moyenne des taux.
    $taux = collect($c1['enfants'])->mapWithKeys(fn ($a) => [substr($a['libelle'], 0, 2) => $a['totaux']['taux_decaissement']]);
    expect(Argent::taux('5000000', '60000000'))->toBe($taux['A1'])->and($c1['totaux']['taux_decaissement'])->toBe(Argent::taux('20000000', '100000000'))
        ->and($c1['totaux']['taux_decaissement'])->not->toBe(Argent::taux(Argent::plus($taux['A1'], $taux['A2']), '200'));
});

it('range les lignes hors PTBA dans leur propre branche, le total général restant exact', function () {
    $lignes = $this->situation->lignes(['exercice_id' => $this->m->exercice->id]);
    $arbre = $this->suivi->arbre($lignes);
    expect(Argent::somme(collect($arbre)->pluck('totaux.credit')))->toBe($this->situation->totaux($lignes)['credit'])
        ->and(Argent::somme(collect($arbre)->pluck('totaux.paye')))->toBe($this->situation->totaux($lignes)['paye']);
    $this->actingAs($this->m->u['admin']);
    $this->get('/situation/consolidation?exercice_id=tous&ptba_id='.$this->ptba->id)->assertOk()->assertSee('Composante')->assertSee('data-bascule', false)->assertSee('Activité 2');
});

/* ---------- Pages, exports, refus ---------- */

it('affiche le détail avec lien vers la dépense, total égal au montant cliqué', function () {
    $this->actingAs($this->m->u['compta']);
    $page = $this->get('/situation/detail?mesure=paye&exercice_id=tous&ptba_id='.$this->ptba->id)->assertOk();
    $page->assertSee($this->op1->reference)->assertSee($this->op2->reference)->assertSee('Rectification')->assertSee('detail-total-evenements', false);
    $this->m->activer();
    $page = $this->get('/situation/detail?mesure=credit&exercice_id=tous&ptba_id='.$this->ptba->id)->assertOk()->assertSee('detail-credits', false);
    $this->m->activer();
    // Le montant de la situation est un lien vers ce détail.
    $this->get('/situation?exercice_id=tous&ptba_id='.$this->ptba->id)->assertOk()->assertSee('/situation/detail?', false);
});

it('refuse un détail sans montant valide, et ne fait rien d\'une mesure inventée', function () {
    $this->actingAs($this->m->u['admin']);
    $this->get('/situation/detail')->assertNotFound();
    $this->get('/situation/detail?mesure=inventee')->assertNotFound();
    $this->get('/situation/detail?mesure=paye&ligne_id=abc&exercice_id=tous')->assertOk(); // filtre illisible ignoré
});

it('exporte le détail et les vues consolidées avec les mêmes totaux, et trace l\'export', function () {
    $this->actingAs($this->m->u['admin']);
    foreach (['detail-situation' => '&mesure=paye', 'consolidation' => '', 'suivi-activite-source' => ''] as $etat => $extra) {
        foreach (['xlsx', 'pdf'] as $format) {
            $this->get("/etats/$etat?exercice_id=tous&ptba_id={$this->ptba->id}&format=$format$extra")->assertOk();
            $this->m->activer();
        }
    }
    expect(JournalAudit::where('action', 'export')->count())->toBe(6);
    $this->get("/etats/detail-situation?exercice_id=tous&ptba_id={$this->ptba->id}&mesure=paye")->assertOk()->assertSee('TOTAL')->assertSee('Décaissé : détail');
    $this->m->activer();
    // Sans montant à détailler, l'état n'est pas produit.
    expect($this->get("/etats/detail-situation?exercice_id=tous&ptba_id={$this->ptba->id}")->status())->not->toBe(200);
    // Ces états techniques ne sont pas proposés dans la liste des états.
    $this->m->activer();
    $this->get('/etats')->assertOk()->assertDontSee('Détail d\'un montant')->assertSee('Suivi par activité et par source')->assertSee('Consolidation PTBA');
});

it('rend les graphiques du tableau de bord cliquables', function () {
    $this->actingAs($this->m->u['admin']);
    $page = $this->get('/tableau-de-bord?exercice_id=tous')->assertOk();
    expect(substr_count($page->getContent(), '&quot;liens&quot;'))->toBeGreaterThanOrEqual(4)
        ->and($page->getContent())->toContain('liensSeries')->toContain('situation?');
});

/* ---------- Isolation ---------- */

it('ne montre jamais les saisies d\'une autre organisation, même avec ses identifiants de ligne ou de PTBA', function () {
    $maLigne = $this->m->activer()->ligne($this->ptba)->id;
    $autre = Monde::creer();
    $ptbaAutre = $autre->ptba();
    $opAutre = $autre->depensePayee($ptbaAutre, '7000000', ['objet' => 'OBJET-SECRET-AUTRE-ORG']);
    $ligneAutre = $autre->ligne($ptbaAutre)->id;
    $elementAutre = $autre->noeud($ptbaAutre, 'C1')->ptba_element_id;

    // Notre administrateur demande le détail de l'autre organisation.
    $this->m->activer();
    $this->actingAs($this->m->u['admin']);
    foreach (['paye', 'credit', 'engage', 'attente'] as $mesure) {
        foreach (["ligne_id=$ligneAutre", "ptba_id={$ptbaAutre->id}", "element_id=$elementAutre"] as $f) {
            $page = $this->get("/situation/detail?mesure=$mesure&exercice_id=tous&$f")->assertOk();
            $page->assertDontSee('OBJET-SECRET-AUTRE-ORG');
            $this->m->activer();
        }
    }
    $this->get('/situation/consolidation?exercice_id=tous')->assertOk()->assertDontSee('OBJET-SECRET-AUTRE-ORG');
    $this->m->activer();
    expect($this->suivi->detail('paye', ['ligne_id' => $ligneAutre])['total'])->toBe('0.00')
        ->and($this->suivi->detail('credit', ['ptba_id' => $ptbaAutre->id])['total'])->toBe('0.00');

    // Et réciproquement.
    $autre->activer();
    expect($this->suivi->detail('paye', ['ligne_id' => $maLigne])['total'])->toBe('0.00')
        ->and($this->suivi->croise($this->situation->lignes(['exercice_id' => null]))['totaux']['paye'])->toBe('7000000.00');
    Tenant::pour($this->m->org->id, fn () => expect($this->suivi->detail('paye', [])['total'])->toBe('20000000.00'));
});
