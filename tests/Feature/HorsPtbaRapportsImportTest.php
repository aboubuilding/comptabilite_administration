<?php

use App\Enums\StatutPtba;
use App\Enums\TypeElement;
use App\Imports\ImportPtbaService;
use App\Imports\ModelePtbaExcel;
use App\Models as M;
use App\Services\Execution\DepenseService;
use App\Services\IndicateursService;
use App\Services\LigneHorsService;
use App\Services\Ptba\PtbaService;
use App\Services\Ptba\StructurePtbaService;
use App\Services\Reporting\SituationService;
use App\Services\TdrService;
use App\Support\Argent;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\Monde;

beforeEach(function () {
    $this->m = Monde::creer();
});

function ligneHors(Monde $m, string $credit = '8000000'): M\LigneBudgetaire
{
    $categorie = M\CategorieDepense::firstOrCreate(['code' => 'FONCT'], ['libelle' => 'Fonctionnement']);

    return app(LigneHorsService::class)->enregistrer(['exercice_id' => $m->exercice->id, 'code' => 'HP-'.bin2hex(random_bytes(3)), 'libelle' => 'Fournitures', 'categorie_depense_id' => $categorie->id,
        'direction_id' => $m->direction->id, 'credits' => [$m->sources['ETAT']->id => $credit]], $m->u['compta'])->refresh();
}

/** Dépense hors PTBA (circuit hors PIP : ordonnancement → engagement → décaissement), engagée du même montant. */
function engagerHors(Monde $m, M\LigneBudgetaire $l, string $montant, array $extra = []): M\Operation
{
    $m->activer();
    $op = app(DepenseService::class)->lancer($extra + ['ligne_budgetaire_id' => $l->id, 'source_id' => $m->sources['ETAT']->id, 'montant' => $montant,
        'date_evenement' => $m->jour('02-01'), 'objet' => 'Papeterie', 'beneficiaire' => 'Librairie'], $m->u['compta']);
    $m->saisir($op, 'engagement', $montant);

    return $op;
}

/** Dépense du PTBA (ligne A1) ordonnancée et engagée du même montant. */
function engager(Monde $m, M\Ptba $ptba, string $montant, array $extra = []): M\Operation
{
    $op = $m->depense($ptba, $montant, $extra);
    $m->saisir($op, 'engagement', $montant);

    return $op;
}

it('applique aussitôt les crédits hors PTBA et plafonne les dépenses', function () {
    $l = ligneHors($this->m, '1000');
    $this->m->payer(engagerHors($this->m, $l, '1000'), '1000');
    refuse(fn () => engagerHors($this->m, $l, '1'), 'Crédits insuffisants');
    $s = app(LigneHorsService::class);
    $donnees = ['code' => $l->code, 'libelle' => 'F', 'categorie_depense_id' => $l->categorie_depense_id, 'direction_id' => $l->direction_id];
    refuse(fn () => $s->enregistrer($donnees + ['credits' => [$this->m->sources['ETAT']->id => '999']], $this->m->u['compta'], $l), 'sous le montant décaissé');
    refuse(fn () => $s->enregistrer($donnees + ['credits' => [$this->m->sources['ETAT']->id => '2000']], $this->m->u['directeur'], $l), 'pas le droit');
    $s->enregistrer($donnees + ['credits' => [$this->m->sources['ETAT']->id => '1500']], $this->m->u['compta'], $l);
    expect(engagerHors($this->m, $l, '500')->exists)->toBeTrue();
});

it('ne modifie aucun taux des PTBA avec une dépense hors PTBA', function () {
    $ptba = $this->m->ptba();
    engager($this->m, $ptba, '10000000');
    $mesure = fn () => app(SituationService::class)->totaux(app(SituationService::class)->lignes(['exercice_id' => $this->m->exercice->id, 'rattachement' => 'ptba']));
    $avant = $mesure();
    engagerHors($this->m, ligneHors($this->m), '5000000');
    expect($mesure())->toBe($avant)->and($avant['taux_engagement'])->toBe('10.00');
    $tout = app(SituationService::class)->totaux(app(SituationService::class)->lignes(['exercice_id' => $this->m->exercice->id]));
    expect($tout['engage'])->toBe('15000000.00')->and($tout['credit'])->toBe('108000000.00');
});

it('filtre séparément le rattachement au PTBA et l\'inscription au PIP (4 combinaisons)', function () {
    $ptba = $this->m->ptba();
    $hors = ligneHors($this->m);
    engager($this->m, $ptba, '1000000', ['inscrit_pip' => true]);
    engager($this->m, $ptba, '2000000', ['inscrit_pip' => false]);
    engagerHors($this->m, $hors, '300000', ['inscrit_pip' => true]);
    engagerHors($this->m, $hors, '400000', ['inscrit_pip' => false]);
    $engage = fn (string $r, string $p) => app(SituationService::class)->totaux(app(SituationService::class)->lignes(['rattachement' => $r, 'pip' => $p]))['engage'];
    expect([$engage('ptba', 'oui'), $engage('ptba', 'non'), $engage('hors_ptba', 'oui'), $engage('hors_ptba', 'non')])
        ->toBe(['1000000.00', '2000000.00', '300000.00', '400000.00']);
});

it('garantit que chaque total égale la somme de son détail, quelle que soit la dimension', function () {
    $ptba = $this->m->ptba();
    $e = engager($this->m, $ptba, '9000000');
    $aTort = engager($this->m, $ptba, '1234567.89', ['source_id' => $this->m->sources['BM']->id]);
    // Annulée à sa propre date : l'engagé de la source revient à zéro.
    app(DepenseService::class)->corriger(M\Evenement::where('operation_id', $aTort->id)->where('type_phase', 'engagement')->firstOrFail(), 'annulation',
        ['date_evenement' => $this->m->jour('05-01'), 'motif' => 'Saisie à tort'], $this->m->u['compta']);
    engager($this->m, $ptba, '1234567.89', ['source_id' => $this->m->sources['BM']->id]);
    $this->m->payer($e, '5000000.50');
    engagerHors($this->m, ligneHors($this->m), '750000.25');

    $service = app(SituationService::class);
    $lignes = $service->lignes(['exercice_id' => $this->m->exercice->id]);
    $total = $service->totaux($lignes);
    expect($total['engage'])->toBe('10984568.14')->and($total['paye'])->toBe('5000000.50');
    foreach (array_keys(SituationService::DIMENSIONS) as $dimension) {
        $groupes = $service->parDimension($lignes, $dimension);
        foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $c) {
            expect(Argent::somme($groupes->pluck('totaux.'.$c)))->toBe($total[$c], "$dimension / $c");
        }
    }
    // Le lien de détail (mêmes filtres) retrouve exactement les montants du groupe.
    foreach ($service->parDimension($lignes, 'activite')->filter(fn ($g) => $g['filtre']) as $g) {
        expect($service->totaux($service->lignes(['exercice_id' => $this->m->exercice->id] + $g['filtre']))['engage'])->toBe($g['totaux']['engage']);
    }
    $mensuel = $service->mensuel(['exercice_id' => $this->m->exercice->id]);
    expect(Argent::somme($mensuel['engage']))->toBe($total['engage'])->and(Argent::somme($mensuel['paye']))->toBe($total['paye']);
});

it('calcule le taux agrégé sur les cumuls et non en moyenne de taux', function () {
    $lignes = collect([
        ['credit' => '100', 'engage' => '100', 'mandate' => '0', 'paye' => '0'],
        ['credit' => '900', 'engage' => '0', 'mandate' => '0', 'paye' => '0'],
    ]);
    $t = app(IndicateursService::class)->totaux($lignes);
    expect($t['taux_engagement'])->toBe('10.00') // et non (100 % + 0 %) / 2
        ->and(app(IndicateursService::class)->totaux(collect())['taux_engagement'])->toBeNull();
});

/* ---------- Excel : export et import ---------- */

function ecrireClasseur(array $rangs): UploadedFile
{
    $chemin = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    $w = new Writer;
    $w->openToFile($chemin);
    $w->addRow(Row::fromValues(array_values(ImportPtbaService::COLONNES)));
    foreach ($rangs as $r) {
        $w->addRow(Row::fromValues(array_map(fn ($c) => $r[$c] ?? '', array_keys(ImportPtbaService::COLONNES))));
    }
    $w->close();

    return new UploadedFile($chemin, 'ptba.xlsx', null, null, true);
}

/** Une composante complète : activité, résultat attendu, ligne à deux sources. */
function rangsValides(array $ajouts = []): array
{
    return array_merge([
        ['niveau' => 'Composante', 'code' => 'CI', 'libelle' => 'Composante importée', 'budget' => '5000000'],
        ['niveau' => 'Activité', 'code' => 'AI', 'parent' => 'CI', 'libelle' => 'Activité importée'],
        ['niveau' => 'Résultat attendu', 'parent' => 'AI', 'libelle' => 'Agents formés', 'unite' => 'agents', 'cible' => '30'],
        ['niveau' => 'Ligne budgétaire', 'code' => 'LI', 'parent' => 'AI', 'libelle' => 'Ligne importée', 'source' => 'ETAT', 'montant' => '1500000'],
        ['niveau' => 'Ligne budgétaire', 'code' => 'LI', 'parent' => 'AI', 'libelle' => 'Ligne importée', 'source' => 'BM', 'montant' => '2 500 000,50'],
    ], $ajouts);
}

function compteurs(): array
{
    return [M\PtbaElement::count(), M\LigneBudgetaire::count(), M\Credit::count(), M\LigneCout::count(), M\Indicateur::count(), M\Tdr::count()];
}

function feuilles(string $chemin): array
{
    $r = new Reader;
    $r->open($chemin);
    $feuilles = [];
    foreach ($r->getSheetIterator() as $f) {
        $feuilles[$f->getName()] = [];
        foreach ($f->getRowIterator() as $row) {
            $feuilles[$f->getName()][] = $row->toArray();
        }
    }
    $r->close();

    return $feuilles;
}

it('importe les lignes valides et liste les lignes rejetées avec leur motif', function () {
    $ptba = $this->m->ptbaVide();
    $service = app(ImportPtbaService::class);
    $import = $service->televerser($ptba, ecrireClasseur(rangsValides([
        ['niveau' => 'Ligne budgétaire', 'code' => 'LI', 'parent' => 'AI', 'libelle' => 'Ligne importée', 'source' => 'ETAT', 'montant' => '1'], // doublon
        ['niveau' => 'Ligne budgétaire', 'code' => 'LJ', 'parent' => 'AI', 'libelle' => 'X', 'source' => 'XXX', 'montant' => '10'],
        ['niveau' => 'Ligne budgétaire', 'code' => 'LK', 'parent' => 'AI', 'libelle' => 'X', 'source' => 'ETAT', 'montant' => 'douze'],
        ['niveau' => 'Répartition par source', 'parent' => 'AI', 'source' => 'ETAT', 'montant' => '10'], // une activité ne se répartit pas
        ['niveau' => 'Activité', 'code' => 'AZ', 'libelle' => 'Sans composante'],
        ['niveau' => 'Résultat attendu', 'parent' => 'AZ', 'libelle' => 'Dépend d\'une rejetée', 'unite' => 'u', 'cible' => '1'],
    ])), $this->m->u['compta']);
    $erreurs = $import->lignes()->get()->mapWithKeys(fn ($l) => [$l->numero => implode(' ', $l->erreurs)]);
    expect($import->statut)->toBe('pret')->and($erreurs[2])->toBe('')->and($erreurs[7])->toContain('Doublon')
        ->and($erreurs[8])->toContain('inconnue')->and($erreurs[9])->toContain('nombre positif')->and($erreurs[10])->toContain('composante')
        ->and($erreurs[11])->toContain('composante')->and($erreurs[12])->toContain('est rejeté')
        ->and($import->rapport['nombre_erreurs'])->toBe(6)->and($import->rapport['nombre_valides'])->toBe(5)
        ->and($import->rapport['total_finance'])->toBe('4000000.50');
    $service->importer($import, $this->m->u['compta']);
    expect($this->m->noeud($ptba->fresh(), 'AI')->libelle)->toBe('Activité importée')
        ->and($ptba->fresh()->versionCourante()->budget_total)->toBe('4000000.50')
        ->and(M\ElementVersion::where('ptba_version_id', $ptba->fresh()->versionCourante()->id)->where('code', 'AZ')->exists())->toBeFalse();

    // Les lignes à corriger se téléchargent, avec leur motif.
    $this->actingAs($this->m->u['compta'])->get("/imports/{$import->id}/rejets")->assertOk()->assertDownload('lignes-a-corriger.xlsx');
});

it('rejette seul le montant qui dépasse une enveloppe et garde la structure', function () {
    $ptba = $this->m->ptbaVide();
    $service = app(ImportPtbaService::class);
    $rangs = rangsValides([
        ['niveau' => 'Activité', 'code' => 'AK', 'parent' => 'CI', 'libelle' => 'Seconde activité'],
        ['niveau' => 'Ligne budgétaire', 'code' => 'LK', 'parent' => 'AK', 'libelle' => 'Petite ligne', 'source' => 'ETAT', 'montant' => '500000'],
    ]);
    $rangs[0]['budget'] = '4000000'; // AI (4 000 000,50) dépasse, AK (500 000) tient
    $import = $service->televerser($ptba, ecrireClasseur($rangs), $this->m->u['compta']);
    $erreurs = $import->lignes()->get()->mapWithKeys(fn ($l) => [$l->numero => implode(' ', $l->erreurs)]);
    expect($import->statut)->toBe('pret')->and($erreurs[5])->toContain('Budget de la composante CI dépassé')->and($erreurs[6])->toContain('dépassé')
        ->and($erreurs[3])->toBe('')->and($erreurs[8])->toBe('')->and($import->rapport['total_finance'])->toBe('500000.00')
        ->and(compteurs()[0])->toBe(0); // la prévisualisation n'écrit rien
    $service->importer($import, $this->m->u['compta']);
    $ptba = $ptba->fresh();
    expect($this->m->noeud($ptba, 'CI')->budget)->toBe('4000000.00')
        ->and($this->m->noeud($ptba, 'AI')->libelle)->toBe('Activité importée') // créée, sans budget
        ->and($ptba->versionCourante()->budget_total)->toBe('500000.00')
        ->and(M\Indicateur::where('ptba_id', $ptba->id)->count())->toBe(1);
});

it('importe en une fois un fichier correct, avec ses totaux par source', function () {
    $ptba = $this->m->ptbaVide();
    $service = app(ImportPtbaService::class);
    $avant = compteurs();
    $import = $service->televerser($ptba, ecrireClasseur(rangsValides()), $this->m->u['compta']);
    expect($import->statut)->toBe('pret')->and($import->rapport['total_finance'])->toBe('4000000.50')
        ->and($import->rapport['par_source'])->toBe(['BM' => '2500000.50', 'ETAT' => '1500000.00'])
        ->and($import->rapport['etats'])->toBe(['nouvelle' => 5])->and(compteurs())->toBe($avant);
    $service->importer($import, $this->m->u['compta']);
    expect($ptba->fresh()->versionCourante()->budget_total)->toBe('4000000.50')
        ->and($this->m->noeud($ptba->fresh(), 'CI')->budget)->toBe('5000000.00')
        ->and(M\Indicateur::where('ptba_id', $ptba->id)->where('libelle', 'Agents formés')->exists())->toBeTrue();
    refuse(fn () => $service->importer($import->fresh(), $this->m->u['compta']), 'déjà été importé');
});

it('cumule les lignes du fichier par activité et répartit par source une composante sans budget saisi (lot 3)', function () {
    $ptba = $this->m->ptbaVide();
    $service = app(ImportPtbaService::class);
    $rangs = rangsValides([
        ['niveau' => 'Ligne budgétaire', 'code' => 'LJ', 'parent' => 'AI', 'libelle' => 'Seconde ligne', 'source' => 'ETAT', 'montant' => '1000000'],
    ]);
    unset($rangs[0]['budget']); // composante sans budget : cumul de ses activités, réparti par source
    $import = $service->televerser($ptba, ecrireClasseur($rangs), $this->m->u['compta']);
    expect($import->statut)->toBe('pret', json_encode($import->rapport['erreurs_globales'], JSON_UNESCAPED_UNICODE));
    $service->importer($import, $this->m->u['compta']);

    $ptba = $ptba->fresh();
    $ai = $this->m->noeud($ptba, 'AI');
    $lignes = M\LigneBudgetaire::where('ptba_element_id', $ai->ptba_element_id)->get();
    $parts = M\ComposanteFinancement::where('ptba_element_id', $this->m->noeud($ptba, 'CI')->ptba_element_id)->get()
        ->mapWithKeys(fn ($p) => [$p->source->code => $p->montant])->sortKeys()->all();
    expect($lignes)->toHaveCount(1)->and($lignes[0]->code)->toBe('AI')
        ->and(M\LigneCout::where('ligne_budgetaire_id', $lignes[0]->id)->value('cout_prevu'))->toBe('5000000.50')
        ->and($parts)->toBe(['BM' => '2500000.50', 'ETAT' => '2500000.00'])
        ->and($this->m->noeud($ptba, 'CI')->budget)->toBe('5000000.50')
        ->and($ptba->versionCourante()->financements()->get()->mapWithKeys(fn ($f) => [$f->source->code => $f->montant])->sortKeys()->all())
        ->toBe(['BM' => '2500000.50', 'ETAT' => '2500000.00']);
});

it('conserve un élément engagé depuis la prévisualisation au lieu de le retirer', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $service = app(ImportPtbaService::class);
    // Le fichier ne reprend pas A1 : elle serait retirée, ce qui est possible tant que rien n'y est engagé.
    $import = $service->televerser($ptba, ecrireClasseur(rangsValides()), $u);
    expect($import->statut)->toBe('pret')->and(array_column($import->rapport['retraits'], 'code'))->toContain('A1');
    // Entre-temps, une dépense est lancée sur A1.
    $this->m->depense($ptba, '1000000');
    $service->importer($import, $u);
    $v = $ptba->fresh()->versionCourante();
    expect(M\ElementVersion::where('ptba_version_id', $v->id)->whereIn('code', ['A1', 'C1', 'AI'])->count())->toBe(3)
        ->and(implode(' ', $import->fresh()->rapport['erreurs_globales']))->toContain('Activité A1 absente du fichier');
});

it('exporte un PTBA en Excel puis le réimporte à l\'identique dans un PTBA vide', function () {
    $ptba = $this->m->ptba('P-SRC', '120000000');
    $u = $this->m->u['compta'];
    $structure = app(StructurePtbaService::class);
    $structure->ajouterElement($ptba->versionCourante(), TypeElement::Composante, $this->m->noeud($ptba, 'C1')->ptba_element_id,
        ['code' => 'C1.1', 'libelle' => 'Sous-composante', 'budget' => '20000000'], $u);
    app(TdrService::class)->creer($ptba, $this->m->noeud($ptba, 'A1')->ptba_element_id, ['titre' => 'Mission', 'montant' => '7000000'], $u);
    engager($this->m, $ptba, '3000000');

    $chemin = app(ModelePtbaExcel::class)->exporter($ptba->fresh()->load('exercice'));
    $f = feuilles($chemin);
    expect(array_keys($f))->toBe(['PTBA', 'Exécution', 'Aide'])->and($f['PTBA'][0])->toBe(array_values(ImportPtbaService::COLONNES))
        ->and(collect($f['PTBA'])->skip(1)->pluck(0)->unique()->values()->all())
        ->toContain('Composante', 'Activité', 'Résultat attendu', 'Ligne budgétaire', 'TDR');
    $total = collect($f['Exécution'])->first(fn ($r) => $r[0] === 'TOTAL');
    expect((float) $total[6])->toBe(3000000.0);

    $cible = app(PtbaService::class)->creer(['exercice_id' => $this->m->exercice->id, 'direction_id' => $this->m->direction->id, 'responsable_id' => $u->id, 'code' => 'P-CIBLE', 'intitule' => 'Copie'], $u);
    $service = app(ImportPtbaService::class);
    $import = $service->televerser($cible, new UploadedFile($chemin, 'export.xlsx', null, null, true), $u);
    expect($import->statut)->toBe('pret', json_encode([$import->rapport['erreurs_globales'], $import->lignes()->get()->pluck('erreurs')->filter()->values()], JSON_UNESCAPED_UNICODE));
    $service->importer($import, $u);

    $resume = fn (M\Ptba $p) => [
        'noeuds' => M\ElementVersion::where('ptba_version_id', $p->fresh()->version_en_vigueur_id)->orderBy('code')->get()->map(fn ($n) => [$n->code, $n->libelle, $n->budget])->all(),
        'couts' => Argent::somme($p->fresh()->versionCourante()->couts()->pluck('cout_prevu')),
        'credits' => $p->fresh()->versionCourante()->credits()->get()->groupBy('source_id')->map(fn ($g) => Argent::somme($g->pluck('montant')))->sortKeys()->all(),
        'resultats' => M\Indicateur::where('ptba_id', $p->id)->orderBy('libelle')->pluck('libelle')->all(),
        'tdr' => M\Tdr::where('ptba_id', $p->id)->pluck('montant')->all(),
    ];
    expect($resume($cible))->toBe($resume($ptba))
        ->and(M\Operation::where('ptba_id', $cible->id)->count())->toBe(0);
});

it('propose un modèle réimportable tel quel et télécharge l\'export depuis l\'application', function () {
    $ptba = $this->m->ptba();
    expect(feuilles(app(ModelePtbaExcel::class)->modele())['PTBA'][0])->toBe(array_values(ImportPtbaService::COLONNES));
    $this->actingAs($this->m->u['directeur'])->get("/ptbas/{$ptba->id}/excel")->assertOk()->assertDownload('ptba-1.xlsx');
});

it('refuse l\'import sur un PTBA clôturé ou sans droit', function () {
    $ptba = $this->m->ptba();
    $service = app(ImportPtbaService::class);
    refuse(fn () => $service->televerser($ptba, ecrireClasseur(rangsValides()), $this->m->u['directeur']), 'pas le droit');
    app(PtbaService::class)->changerStatut($ptba, StatutPtba::Cloture, $this->m->u['compta']);
    refuse(fn () => $service->televerser($ptba->fresh(), ecrireClasseur(rangsValides()), $this->m->u['compta']), 'PTBA en cours');
});
