<?php

use App\Imports\ImportPtbaService;
use App\Imports\ModelePtbaExcel;
use App\Models as M;
use App\Services\Ptba\StructurePtbaService;
use App\Services\Reporting\EtatsService;
use App\Services\TdrService;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\Monde;

/*
 * Lot 4 : réimport. Le fichier décrit tout le PTBA ; chaque élément est reconnu par son code. Rien n'est créé en
 * double, ce qui a changé est mis à jour, ce qui manque est retiré sauf s'il porte déjà une exécution.
 */

beforeEach(function () {
    $this->m = Monde::creer();
});

/** Lignes de la feuille « PTBA » d'un export, en tableaux colonne => valeur. */
function rangsExport(M\Ptba $ptba): array
{
    $r = new Reader;
    $r->open(app(ModelePtbaExcel::class)->exporter($ptba->fresh()->load('exercice')));
    $rangs = [];
    foreach ($r->getSheetIterator() as $feuille) {
        foreach ($feuille->getRowIterator() as $i => $row) {
            if ($i > 1) {
                $v = array_pad(array_map(fn ($x) => is_float($x) || is_int($x) ? (string) $x : (string) $x, $row->toArray()), count(ImportPtbaService::COLONNES), '');
                $rangs[] = array_combine(array_keys(ImportPtbaService::COLONNES), array_slice($v, 0, count(ImportPtbaService::COLONNES)));
            }
        }
        break;
    }
    $r->close();

    return $rangs;
}

function classeurReimport(array $rangs): UploadedFile
{
    $chemin = tempnam(sys_get_temp_dir(), 'reimp').'.xlsx';
    $w = new Writer;
    $w->openToFile($chemin);
    $w->addRow(Row::fromValues(array_values(ImportPtbaService::COLONNES)));
    foreach ($rangs as $r) {
        $w->addRow(Row::fromValues(array_map(fn ($c) => $r[$c] ?? '', array_keys(ImportPtbaService::COLONNES))));
    }
    $w->close();

    return new UploadedFile($chemin, 'reimport.xlsx', null, null, true);
}

function photo(M\Ptba $ptba): array
{
    $v = $ptba->fresh()->versionCourante();

    return [
        'elements' => M\ElementVersion::where('ptba_version_id', $v->id)->orderBy('code')->get()->map(fn ($n) => [$n->code, $n->libelle, (string) $n->budget, $n->date_debut?->toDateString()])->all(),
        'lignes' => M\LigneBudgetaire::where('ptba_id', $ptba->id)->count(),
        'couts' => M\LigneCout::where('ptba_version_id', $v->id)->orderBy('ligne_budgetaire_id')->pluck('cout_prevu')->all(),
        'credits' => M\Credit::where('ptba_version_id', $v->id)->orderBy('ligne_budgetaire_id')->orderBy('source_id')->pluck('montant')->all(),
        'parts' => M\ComposanteFinancement::where('ptba_version_id', $v->id)->orderBy('source_id')->pluck('montant')->all(),
        'programmation' => M\ProgrammationFinanciere::where('ptba_version_id', $v->id)->orderBy('mois')->pluck('montant', 'mois')->all(),
        'indicateurs' => M\Indicateur::where('ptba_id', $ptba->id)->count(),
        'cibles' => M\IndicateurCible::where('ptba_version_id', $v->id)->pluck('cible')->all(),
        'programmation_physique' => M\Programmation::where('ptba_version_id', $v->id)->count(),
        'tdr' => M\Tdr::where('ptba_id', $ptba->id)->count(),
        'budget' => [$v->budget_total, $v->financements()->orderBy('source_id')->pluck('montant')->all()],
    ];
}

it('réimporte son propre export sans rien créer en double : chaque ligne est « Inchangée »', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $s = app(StructurePtbaService::class);
    $s->recalculerFinancementComposante($this->m->noeud($ptba, 'C1'), $u);
    $s->programmerActivite($this->m->noeud($ptba, 'A1'), [3 => '10000000', 9 => '20000000'], $u);
    app(TdrService::class)->creer($ptba, $this->m->noeud($ptba, 'A1')->ptba_element_id, ['titre' => 'Mission', 'montant' => '7000000'], $u);
    $avant = photo($ptba);

    $service = app(ImportPtbaService::class);
    $import = $service->televerser($ptba, classeurReimport(rangsExport($ptba)), $u);
    expect($import->statut)->toBe('pret', json_encode([$import->rapport['erreurs_globales'], $import->lignes()->get()->pluck('erreurs')->filter()->values()], JSON_UNESCAPED_UNICODE))
        ->and(array_keys($import->rapport['etats']))->toBe(['inchangee'])
        ->and($import->rapport['retraits'])->toBe([]);
    $service->importer($import, $u);
    expect(photo($ptba))->toBe($avant);
});

it('met à jour ce qui a changé, ajoute le nouveau et retire ce qui manque, en une fois', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $rangs = collect(rangsExport($ptba))
        // A2 et ses lignes ne sont plus dans le fichier : A2 sera retirée.
        ->reject(fn ($r) => $r['code'] === 'A2' || $r['parent'] === 'A2')
        ->map(function ($r) {
            if ($r['niveau'] === 'Activité' && $r['code'] === 'A1') {
                $r['libelle'] = 'Activité 1 renommée';
                $r['m6'] = '5000000';
            }
            if ($r['niveau'] === 'Ligne budgétaire' && $r['source'] === 'ETAT') {
                $r['montant'] = '20000000'; // A1 : 25 M → 20 M pour l'État
                $r['budget'] = '';
            }
            if ($r['niveau'] === 'Ligne budgétaire') {
                $r['budget'] = '';
            }
            if ($r['niveau'] === 'Résultat attendu') {
                $r['cible'] = '120';
            }

            return $r;
        })->values()->all();
    $rangs[] = ['niveau' => 'Activité', 'code' => 'A3', 'parent' => 'C1', 'libelle' => 'Activité nouvelle'];
    $rangs[] = ['niveau' => 'Ligne budgétaire', 'code' => 'A3', 'parent' => 'A3', 'libelle' => 'Activité nouvelle', 'source' => 'UE', 'montant' => '4000000'];
    $rangs[] = ['niveau' => 'Répartition par source', 'parent' => 'C1', 'source' => 'ETAT', 'montant' => '20000000'];
    $rangs[] = ['niveau' => 'Répartition par source', 'parent' => 'C1', 'source' => 'BM', 'montant' => '35000000'];
    $rangs[] = ['niveau' => 'Répartition par source', 'parent' => 'C1', 'source' => 'UE', 'montant' => '4000000'];
    foreach ($rangs as &$r) {
        if (($r['niveau'] ?? '') === 'Composante') {
            $r['budget'] = ''; // budget = somme de la répartition du fichier
        }
    }
    unset($r);

    $service = app(ImportPtbaService::class);
    $import = $service->televerser($ptba, classeurReimport($rangs), $u);
    expect($import->statut)->toBe('pret', json_encode([$import->rapport['erreurs_globales'], $import->lignes()->get()->pluck('erreurs')->filter()->values()], JSON_UNESCAPED_UNICODE))
        ->and($import->rapport['retraits'])->toEqual([['niveau' => 'Activité', 'code' => 'A2', 'libelle' => 'Activité 2']]);
    $a1 = $import->lignes()->get()->first(fn ($l) => $l->donnees['code'] === 'A1' && $l->donnees['type'] === 'activite');
    expect($a1->donnees['etat'])->toBe('maj')->and(implode(' ', $a1->donnees['changements']))->toContain('Activité 1 renommée')->toContain('Budget');
    $lignesAvant = M\LigneBudgetaire::count();
    $service->importer($import, $u);

    $ptba = $ptba->fresh();
    $v = $ptba->versionCourante();
    $a1 = $this->m->noeud($ptba, 'A1');
    $c1 = $this->m->noeud($ptba, 'C1');
    expect($a1->libelle)->toBe('Activité 1 renommée')
        ->and(M\LigneCout::where('ptba_version_id', $v->id)->where('ligne_budgetaire_id', $this->m->ligne($ptba, 'A1')->id)->value('cout_prevu'))->toBe('55000000.00')
        ->and(M\ElementVersion::where('ptba_version_id', $v->id)->where('code', 'A2')->exists())->toBeFalse()
        ->and(M\LigneBudgetaire::count())->toBe($lignesAvant + 1) // seule A3 reçoit une ligne
        ->and($c1->budget)->toBe('59000000.00')
        ->and(M\ComposanteFinancement::where('ptba_version_id', $v->id)->count())->toBe(3)
        ->and(M\ProgrammationFinanciere::where('ptba_version_id', $v->id)->where('ptba_element_id', $a1->ptba_element_id)->pluck('montant', 'mois')->all())->toBe([6 => '5000000.00'])
        ->and(M\IndicateurCible::where('ptba_version_id', $v->id)->value('cible'))->toBe('120.00')
        ->and(M\Programmation::where('ptba_version_id', $v->id)->count())->toBe(2) // programmation physique conservée
        ->and($v->budget_total)->toBe('59000000.00');
});

it('conserve une activité engagée et ne déplace rien, sans bloquer le reste', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $this->m->depense($ptba, '3000000');
    $avant = photo($ptba);
    $service = app(ImportPtbaService::class);

    // A1 (engagée) absente du fichier : conservée, et signalée.
    $sansA1 = collect(rangsExport($ptba))->reject(fn ($r) => $r['code'] === 'A1' || $r['parent'] === 'A1')->values()->all();
    $import = $service->televerser($ptba, classeurReimport($sansA1), $u);
    expect(array_column($import->rapport['retraits'], 'code'))->not->toContain('A1')
        ->and(implode(' ', $import->rapport['erreurs_globales']))->toContain('Activité A1 absente du fichier')->toContain('dépenses y sont rattachées');

    // A1 sous une autre composante : la ligne est rejetée, la nouvelle composante est créée.
    $deplace = collect(rangsExport($ptba))->map(fn ($r) => $r['code'] === 'A1' && $r['niveau'] === 'Activité' ? array_merge($r, ['parent' => 'C9']) : $r)->all();
    $deplace[] = ['niveau' => 'Composante', 'code' => 'C9', 'libelle' => 'Autre', 'budget' => '1000000'];
    $import = $service->televerser($ptba, classeurReimport($deplace), $u);
    expect($import->statut)->toBe('pret')->and($import->rapport['retraits'])->toBe([])
        ->and($import->lignes()->get()->pluck('erreurs')->flatten()->implode(' '))->toContain('ne déplace pas');
    expect(photo($ptba))->toBe($avant); // la prévisualisation n'écrit rien

    // Un TDR existant ne change pas de montant par import.
    app(TdrService::class)->creer($ptba, $this->m->noeud($ptba, 'A2')->ptba_element_id, ['titre' => 'Étude', 'montant' => '5000000'], $u);
    $tdr = collect(rangsExport($ptba))->map(fn ($r) => $r['niveau'] === 'TDR' ? array_merge($r, ['budget' => '6000000']) : $r)->all();
    $import = $service->televerser($ptba, classeurReimport($tdr), $u);
    expect($import->lignes()->get()->pluck('erreurs')->flatten()->implode(' '))->toContain('ne modifie pas un TDR');
    $service->importer($import, $u);
    expect(M\Tdr::where('ptba_id', $ptba->id)->value('montant'))->toBe('5000000.00')
        ->and(array_diff_key(photo($ptba), ['tdr' => 1]))->toBe(array_diff_key($avant, ['tdr' => 1]));
});

it('écarte seules une programmation trop forte et une répartition incohérente', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $service = app(ImportPtbaService::class);
    $avant = photo($ptba);
    $rangs = collect(rangsExport($ptba))->map(fn ($r) => $r['code'] === 'A2' && $r['niveau'] === 'Activité' ? array_merge($r, ['m1' => '30000000', 'm2' => '20000000']) : $r)->all();
    $import = $service->televerser($ptba, classeurReimport($rangs), $u);
    $reserves = $import->lignes()->get()->flatMap(fn ($l) => $l->donnees['reserves'])->implode(' ');
    expect($import->statut)->toBe('pret')->and($reserves)->toContain('Programmation financière non reprise');

    $rangs = rangsExport($ptba);
    $rangs[] = ['niveau' => 'Répartition par source', 'parent' => 'C1', 'source' => 'ETAT', 'montant' => '10000000'];
    $import = $service->televerser($ptba, classeurReimport($rangs), $u);
    expect($import->statut)->toBe('pret')->and($import->lignes()->get()->pluck('erreurs')->flatten()->implode(' '))->toContain('Composante C1');
    $service->importer($import, $u);
    expect(photo($ptba))->toBe($avant); // composante C1 laissée telle quelle
});

it('refuse l\'import vers le PTBA d\'une autre organisation', function () {
    $ptba = $this->m->ptba();
    $fichier = classeurReimport(rangsExport($ptba));
    $autre = Monde::creer();
    $this->actingAs($autre->u['compta'])
        ->post('/imports', ['ptba_id' => $ptba->id, 'fichier' => $fichier], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors('ptba_id');
    expect(M\Import::withoutGlobalScopes()->count())->toBe(0);
});

it('donne dans l\'état complet le financement par source et le reste à financer, et la programmation mensuelle', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    app(StructurePtbaService::class)->programmerActivite($this->m->noeud($ptba, 'A1'), [3 => '10000000'], $u);
    $etats = app(EtatsService::class);

    $complet = $etats->construire('ptba-complet', ['ptba_id' => $ptba->id]);
    $colonnes = array_column($complet->colonnes, 0);
    $c1 = collect($complet->lignes)->first(fn ($l) => $l[1] === 'C1');
    $a1 = collect($complet->lignes)->first(fn ($l) => $l[1] === 'A1');
    expect($colonnes)->toBe(['Niveau', 'Code', 'Intitulé', 'Budget', 'BM', 'ETAT', 'PNUD', 'UE', 'Reste à financer', 'Responsable'])
        ->and([$c1[3], $c1[4], $c1[5], $c1[6], $c1[7], $c1[8]])->toBe(['100000000.00', '35000000.00', '40000000.00', '10000000.00', '15000000.00', '0.00'])
        ->and([$a1[3], $a1[4], $a1[5], $a1[6]])->toBe(['60000000.00', '35000000.00', '25000000.00', null])
        ->and($complet->totaux[3])->toBe('100000000.00');

    $prog = $etats->construire('programmation-financiere', ['ptba_id' => $ptba->id]);
    $a1 = collect($prog->lignes)->first(fn ($l) => $l[0] === 'A1');
    expect($a1[2])->toBe('60000000.00')->and($a1[5])->toBe('10000000.00') // mars
        ->and($a1[15])->toBe('10000000.00')->and($a1[16])->toBe('50000000.00')
        ->and($prog->totaux[16])->toBe('90000000.00');
});
