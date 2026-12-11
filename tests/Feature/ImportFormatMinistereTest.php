<?php

use App\Imports\FormatMinistere;
use App\Imports\ImportPtbaService;
use App\Imports\ModelePtbaExcel;
use App\Models as M;
use App\Services\ProjetService;
use App\Services\Ptba\PtbaService;
use App\Support\Argent;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\Monde;

beforeEach(function () {
    $this->m = Monde::creer();
    $u = $this->m->u['compta'];
    $this->cible = app(PtbaService::class)->creer(['exercice_id' => $this->m->exercice->id, 'direction_id' => $this->m->direction->id, 'responsable_id' => $u->id,
        'code' => 'P-TERROIRS', 'intitule' => 'Terroirs villageois'], $u);
});

/**
 * Classeur au format du ministère, disposé comme « ptba.xlsx » : titre, en-tête sur deux lignes (colonnes A à Y),
 * composantes, résultats, activités, total. $corps : liste de [libellé, budget, PNUD, Etat, résultats, indicateur, unité, cible, mois cochés, responsables, structures].
 */
function classeurMinistere(array $corps, ?string $total = null, ?int $annee = null): UploadedFile
{
    $chemin = tempnam(sys_get_temp_dir(), 'min').'.xlsx';
    $w = new Writer;
    $w->openToFile($chemin);
    $rang = fn (array $v) => Row::fromValues(array_replace(array_fill(0, 25, ''), $v));
    $w->addRow($rang([0 => 'APPUI AU DÉVELOPPEMENT DES TERROIRS']));
    $w->addRow($rang([1 => 'Plan de travail et budget annuel '.($annee ?? date('Y'))]));
    $w->addRow(Row::fromValues([]));
    $w->addRow($rang([0 => 'Code ', 1 => 'Libellés', 2 => 'Poids', 3 => 'Budget prévisionnel', 5 => 'Financement (FCFA)', 7 => 'Résultats', 8 => 'Indicateur de mesure',
        9 => 'Unité', 10 => 'Valeur cible', 11 => 'Période de réalisation', 23 => 'Acteurs']));
    $w->addRow($rang([3 => 'FCFA', 4 => 'Devise', 5 => 'PNUD (Don)', 6 => 'Etat', 23 => 'Responsables', 24 => 'Structures impliquées']
        + array_combine(range(11, 22), ['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'])));
    foreach ($corps as $l) {
        $l = array_pad($l, 11, '');
        $w->addRow($rang([1 => $l[0], 3 => $l[1], 5 => $l[2], 6 => $l[3], 7 => $l[4], 8 => $l[5], 9 => $l[6], 10 => $l[7], 23 => $l[9], 24 => $l[10]]
            + array_fill_keys(array_map(fn ($m) => 10 + $m, $l[8] ?: []), 'x')));
    }
    if ($total !== null) {
        $w->addRow($rang([0 => 'Total général', 3 => $total]));
    }
    $w->addRow($rang([1 => 'Le Coordonnateur', 3 => 'Le Directeur']));
    $w->close();

    return new UploadedFile($chemin, 'ptba.xlsx', null, null, true);
}

function corpsTerroirs(): array
{
    return [
        ['Composante 2 : Amélioration de la couverture forestière'],
        ['Résultat 2.1 La couverture forestière est améliorée', 312000000],
        ['Activité 2.1.1 : Création des plantations communales', 50000000, 50000000, 0, 'Plantations créées', 'Superficie de plantation', 'ha', 35, [3, 4, 5], 'MERF', 'PNUD'],
        ['Activité 2.1.2 : Appui à la surveillance environnementale', 262000000, 12000000, 250000000, 'Surveillance assurée',
            "Nombre d'équipements\n\nNombre de campagnes", "Nombre\n\nNombre", "2\n\n3", [], 'MERF'],
        ['Composante 4 : Gestion du projet'],
        ['Résultat 4. Fonctionnement de l\'unité de coordination', 38000000],
        ['Activité 4.1.1 :Complément de salaire', 38000000, '', 38000000, 'Salaires complétés', 'Nombre de personnes', 'Nombre', 5, [1, 12], 'MERF', 'MEF'],
    ];
}

it('reconnaît le format ministère et le traduit en composantes, activités, lignes et résultats', function () {
    $service = app(ImportPtbaService::class);
    $import = $service->televerser($this->cible, classeurMinistere(corpsTerroirs(), '350000000'), $this->m->u['compta']);
    $erreurs = $import->lignes()->get()->pluck('erreurs')->flatten()->all();
    expect($import->format)->toBe(FormatMinistere::FORMAT)
        ->and($import->statut)->toBe('pret', json_encode([$import->rapport['erreurs_globales'], $erreurs], JSON_UNESCAPED_UNICODE))
        ->and($import->rapport['compte'])->toEqual(['composante' => 4, 'activite' => 3, 'ligne' => 4, 'resultat' => 4])
        ->and($import->rapport['par_source'])->toBe(['ETAT' => '288000000.00', 'PNUD' => '62000000.00'])
        ->and($import->lignes()->first()->numero)->toBe(6); // numéro de ligne Excel, lignes vides comprises

    $service->importer($import, $this->m->u['compta']);
    $ptba = $this->cible->fresh();
    expect($ptba->versionCourante()->budget_total)->toBe('350000000.00')
        ->and($this->m->noeud($ptba, 'C2')->budget)->toBe('312000000.00')
        ->and($this->m->noeud($ptba, 'C4')->budget)->toBe('38000000.00');

    // La ligne « Résultat » est une sous-composante, qui reçoit ses activités.
    $r = $this->m->noeud($ptba, 'R2.1');
    expect($r->libelle)->toBe('La couverture forestière est améliorée')->and($r->budget)->toBe('312000000.00')
        ->and($r->parent_element_id)->toBe($this->m->noeud($ptba, 'C2')->ptba_element_id)
        ->and($this->m->noeud($ptba, 'A2.1.1')->parent_element_id)->toBe($r->ptba_element_id);

    $a = $this->m->noeud($ptba, 'A2.1.1');
    expect($a->libelle)->toBe('Création des plantations communales')
        ->and($a->date_debut->format('m-d'))->toBe('03-01')->and($a->date_fin->format('m-d'))->toBe('05-31')
        ->and($a->description)->toContain('Plantations créées')->toContain('Responsables : MERF')->toContain('Structures impliquées : PNUD')
        ->and($this->m->noeud($ptba, 'A4.1.1')->date_fin->format('m-d'))->toBe('12-31');

    // Une ligne par activité (au code de l'activité), un crédit par source non nulle.
    $ligne = M\LigneBudgetaire::where('code', 'A2.1.2')->firstOrFail();
    $credits = M\Credit::where('ligne_budgetaire_id', $ligne->id)->get()->mapWithKeys(fn ($c) => [$c->source->code => $c->montant])->sortKeys()->all();
    expect($credits)->toBe(['ETAT' => '250000000.00', 'PNUD' => '12000000.00']);

    // Chaque composante est répartie par source : cumul de ses activités (lot 3).
    $parts = M\ComposanteFinancement::where('ptba_element_id', $this->m->noeud($ptba, 'C2')->ptba_element_id)->get()
        ->mapWithKeys(fn ($p) => [$p->source->code => $p->montant])->sortKeys()->all();
    expect($parts)->toBe(['ETAT' => '250000000.00', 'PNUD' => '62000000.00']);

    // Un résultat attendu par indicateur, unités et cibles dans le même ordre.
    $resultats = M\Indicateur::where('ptba_id', $ptba->id)->orderBy('id')->get()->map(fn ($i) => [$i->libelle, $i->unite]);
    expect($resultats->all())->toContain(["Nombre d'équipements", 'Nombre'], ['Nombre de campagnes', 'Nombre'], ['Superficie de plantation', 'ha'])
        ->and(M\PtbaElement::where('ptba_id', $ptba->id)->count())->toBe(7); // 2 composantes, 2 « Résultat » en sous-composantes, 3 activités
});

it('importe malgré des montants qui ne se recoupent pas, en le signalant', function () {
    $corps = corpsTerroirs();
    $corps[2][1] = 51000000; // budget prévisionnel différent de PNUD + État
    $service = app(ImportPtbaService::class);
    $import = $service->televerser($this->cible, classeurMinistere($corps, '360000000'), $this->m->u['compta']);
    $reserves = $import->lignes()->get()->mapWithKeys(fn ($l) => [$l->numero.$l->donnees['type'] => implode(' ', $l->donnees['reserves'])]);
    expect($import->statut)->toBe('pret')->and($import->rapport['nombre_erreurs'])->toBe(0)
        ->and($reserves['8activite'])->toContain('différent de la somme des financements')
        ->and(implode(' ', $import->rapport['erreurs_globales']))->toContain('Total général du fichier');
    $service->importer($import, $this->m->u['compta']);
    expect($this->cible->fresh()->versionCourante()->budget_total)->toBe('350000000.00');
});

it('importe la structure et signale une source inconnue, un montant illisible, une ligne non reconnue et une autre année', function () {
    $corps = corpsTerroirs();
    $corps[3][3] = 'deux cents';
    $corps[] = ['Appui divers sans préfixe', 1000, '', 1000];
    M\SourceFinancement::where('code', 'PNUD')->update(['actif' => false]);
    $service = app(ImportPtbaService::class);
    $import = $service->televerser($this->cible, classeurMinistere($corps, null, (int) date('Y') - 1), $this->m->u['compta']);
    $texte = $import->lignes()->get()->flatMap(fn ($l) => [...$l->erreurs, ...$l->donnees['reserves']])->implode(' ');
    expect($import->statut)->toBe('pret')->and($import->rapport['nombre_erreurs'])->toBe(1)
        ->and($texte)->toContain('Aucune source de financement active ne correspond à la colonne « PNUD (Don) »')
        ->toContain('« deux cents » n\'est pas un montant')->toContain('Ligne financée non reconnue')
        ->and(implode(' ', $import->rapport['erreurs_globales']))->toContain("indique l'année ".(date('Y') - 1));
    $service->importer($import, $this->m->u['compta']);
    expect(M\PtbaElement::where('ptba_id', $this->cible->id)->count())->toBe(7)
        ->and($this->cible->fresh()->versionCourante()->budget_total)->toBe('38000000.00');
});

it('lit les intitulés du format ministère', function () {
    expect(FormatMinistere::lireLibelle('Activité 4.1.6 Missions de suivi du projet '))->toBe(['activite', '4.1.6', 'Missions de suivi du projet'])
        ->and(FormatMinistere::lireLibelle('Résultat 4. Fonctionnement'))->toBe(['resultat', '4', 'Fonctionnement'])
        ->and(FormatMinistere::lireLibelle('Composante 2 : Gestion'))->toBe(['composante', '2', 'Gestion'])
        ->and(FormatMinistere::lireLibelle('PTF = Partenaire technique')[0])->toBeNull()
        ->and(FormatMinistere::source('PNUD (Don)', M\SourceFinancement::all())?->code)->toBe('PNUD')
        ->and(FormatMinistere::source('Etat', M\SourceFinancement::all())?->code)->toBe('ETAT');
});

it('propose le modèle au format ministère, réimportable une fois les colonnes de bailleurs adaptées', function () {
    $this->actingAs($this->m->u['compta'])->get('/imports/modele')->assertOk()->assertDownload('modele-ptba.xlsx');
    $this->actingAs($this->m->u['compta'])->get('/imports/modele?format=detaille')->assertOk()->assertDownload('modele-ptba-detaille.xlsx');

    Tenant::definir($this->m->org->id);
    // Le modèle cite « BAILLEUR 1 » et « BAILLEUR 2 » : on les crée, comme le ferait l'utilisateur.
    foreach (['BAILLEUR 1', 'BAILLEUR 2'] as $code) {
        M\SourceFinancement::create(['code' => $code, 'libelle' => $code, 'type' => 'bailleur']);
    }
    $chemin = app(ModelePtbaExcel::class)->modeleMinistere();
    $import = app(ImportPtbaService::class)->televerser($this->cible, new UploadedFile($chemin, 'modele.xlsx', null, null, true), $this->m->u['compta']);
    expect($import->format)->toBe(FormatMinistere::FORMAT)
        ->and($import->statut)->toBe('pret', json_encode([$import->rapport['erreurs_globales'], $import->lignes()->get()->pluck('erreurs')->filter()->values()], JSON_UNESCAPED_UNICODE))
        ->and($import->rapport['total_finance'])->toBe('26000000.00');
});

it('refuse un import qui ferait dépasser le coût total du projet du PTBA (lot 2)', function () {
    $u = $this->m->u['compta'];
    $a = $this->m->exercice->annee;
    $projet = app(ProjetService::class)->enregistrer(['code' => 'PIP-T', 'intitule' => 'Terroirs', 'date_debut' => "$a-01-01",
        'date_fin' => "$a-12-31", 'cout_total' => '300000000'], $u);
    app(PtbaService::class)->modifier($this->cible, ['exercice_id' => $this->cible->exercice_id, 'direction_id' => $this->cible->direction_id,
        'responsable_id' => $u->id, 'code' => $this->cible->code, 'intitule' => $this->cible->intitule, 'projet_id' => $projet->id], $u);
    $service = app(ImportPtbaService::class);
    $import = $service->televerser($this->cible->fresh(), classeurMinistere(corpsTerroirs(), '350000000'), $u);
    // Le dépassement apparaît dès la prévisualisation : seul ce qui entre dans le coût du projet est importé.
    expect($import->statut)->toBe('pret')->and($import->lignes()->get()->pluck('erreurs')->flatten()->implode(' '))->toContain('Coût total du projet PIP-T dépassé');
    $service->importer($import, $u);
    $v = $this->cible->fresh()->versionCourante();
    expect(Argent::superieur($v->budget_total, '300000000'))->toBeFalse()
        ->and(M\PtbaElement::where('ptba_id', $this->cible->id)->count())->toBe(7);
});

it('laisse à leur place les activités importées avant que « Résultat » devienne une sous-composante', function () {
    $service = app(ImportPtbaService::class);
    $sansResultats = array_values(array_filter(corpsTerroirs(), fn ($l) => ! str_starts_with($l[0], 'Résultat')));
    $service->importer($service->televerser($this->cible, classeurMinistere($sansResultats, '350000000'), $this->m->u['compta']), $this->m->u['compta']);

    $import = $service->televerser($this->cible->fresh(), classeurMinistere(corpsTerroirs(), '350000000'), $this->m->u['compta']);
    expect($import->statut)->toBe('pret')->and($import->rapport['nombre_erreurs'])->toBe(0)
        ->and($import->rapport['compte']['composante'])->toBe(2);
    $service->importer($import, $this->m->u['compta']);
    expect(M\PtbaElement::where('ptba_id', $this->cible->id)->count())->toBe(5);
});
