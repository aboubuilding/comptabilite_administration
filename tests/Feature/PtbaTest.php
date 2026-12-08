<?php

use App\Enums\StatutPtba;
use App\Enums\TypeElement;
use App\Models as M;
use App\Models\Avenant;
use App\Models\ElementVersion;
use App\Models\Engagement;
use App\Models\Exercice;
use App\Models\Indicateur;
use App\Models\PtbaFinancement;
use App\Models\Realisation;
use App\Models\Tdr;
use App\Services\MarcheService;
use App\Services\Ptba\CoherencePtba;
use App\Services\Ptba\EnveloppeComposante;
use App\Services\Ptba\PtbaService;
use App\Services\Ptba\StructurePtbaService;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Services\TdrService;
use App\Support\Argent;
use Tests\Support\Monde;

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptbas = app(PtbaService::class);
    $this->structure = app(StructurePtbaService::class);
});

/**
 * Ajoute au budget d'une activité un montant financé par l'État. Le budget total et la contribution de l'État au PTBA
 * sont d'abord relevés d'autant : seule l'enveloppe de la composante peut alors refuser.
 */
function ajouterBudget(Monde $m, $ptba, string $activite, string $montant)
{
    $s = app(StructurePtbaService::class);
    $u = $m->u['compta'];
    $v = $ptba->versionCourante();
    $etat = $m->sources['ETAT']->id;
    $annonces = $v->financements()->get()->mapWithKeys(fn ($f) => [$f->source_id => (string) $f->montant])->all();
    $annonces[$etat] = Argent::plus($annonces[$etat] ?? '0', $montant);
    $s->definirBudget($v, Argent::plus($v->fresh()->budget_total, $montant), $annonces, $u);
    $noeud = ElementVersion::with('version')->where('ptba_version_id', $v->id)->where('code', $activite)->firstOrFail();
    $ligne = M\LigneBudgetaire::where('ptba_element_id', $noeud->ptba_element_id)->first();
    $credits = $ligne ? $v->credits()->where('ligne_budgetaire_id', $ligne->id)->get()->mapWithKeys(fn ($c) => [$c->source_id => (string) $c->montant])->all() : [];
    $credits[$etat] = Argent::plus($credits[$etat] ?? '0', $montant);
    $cout = $ligne ? (string) $v->couts()->where('ligne_budgetaire_id', $ligne->id)->value('cout_prevu') : '0';

    return $s->definirBudgetActivite($noeud, Argent::plus($cout, $montant), $credits, $u);
}

it('crée un PTBA aussitôt saisissable, sans validation', function () {
    $ptba = $this->m->ptba();
    expect($ptba->statut)->toBe(StatutPtba::EnCours)->and($ptba->versionCourante()->statut)->toBe('en_vigueur')
        ->and($this->m->engagement($ptba, '1000')->exists)->toBeTrue();
});

it('répartit l\'exemple à 100 000 000 FCFA en 40, 35, 15 et 10 %, sans aucun point à vérifier', function () {
    $ptba = $this->m->ptba();
    $v = $ptba->versionCourante();
    $taux = PtbaFinancement::with('source')->where('ptba_version_id', $v->id)->get()
        ->mapWithKeys(fn ($f) => [$f->source->code => Argent::taux($f->montant, '100000000')])->all();
    expect($v->budget_total)->toBe('100000000.00')->and($taux)->toBe(['ETAT' => '40.00', 'BM' => '35.00', 'UE' => '15.00', 'PNUD' => '10.00']);
    // A2 n'a pas de résultat attendu : la cohérence ne l'exige pas.
    expect(app(CoherencePtba::class)->controler($v))->toBeEmpty();
});

it('signale les incohérences sans bloquer la saisie', function () {
    $ptba = $this->m->ptba();
    $v = $ptba->versionCourante();
    $u = $this->m->u['compta'];
    $this->structure->definirBudget($v, '120000000', $v->financements->pluck('montant', 'source_id')->all(), $u);
    $this->structure->ajouterElement($v, TypeElement::Activite, $this->m->noeud($ptba, 'C1')->ptba_element_id, ['code' => 'A3', 'libelle' => 'Sans rien'], $u);
    $i = Indicateur::where('ptba_id', $ptba->id)->first();
    $this->structure->enregistrerIndicateur($v, $i->ptba_element_id, ['libelle' => 'X', 'unite' => 'u', 'cible' => '10'], [1 => '8', 2 => '8'], $u, $i);
    $messages = implode(' | ', app(CoherencePtba::class)->controler($v->fresh()));
    expect($messages)->toContain('diffère du budget total')->toContain('A3 : aucun responsable')->toContain('A3 : période')
        ->toContain('A3 : non budgétée')->toContain('dépasse la cible')
        ->and($this->m->engagement($ptba, '1000')->exists)->toBeTrue();
});

it('fige une seule fois le budget initial, que les saisies suivantes ne modifient pas', function () {
    $ptba = $this->m->ptba('P-GEL', '110000000');
    $u = $this->m->u['compta'];
    $photo = $this->ptbas->figerBudgetInitial($ptba, $u);
    refuse(fn () => $this->ptbas->figerBudgetInitial($ptba, $u), 'déjà figé');
    refuse(fn () => $this->structure->definirBudget($photo, '1', [], $u), 'figé ne se modifie pas');

    ajouterBudget($this->m, $ptba, 'A2', '5000000');
    $nouvelle = $this->structure->ajouterElement($ptba->versionCourante(), TypeElement::Activite, $this->m->noeud($ptba, 'C1')->ptba_element_id, ['code' => 'A9', 'libelle' => 'Ajoutée après le gel'], $u);

    expect(Argent::somme($photo->couts()->pluck('cout_prevu')))->toBe('100000000.00')
        ->and(Argent::somme($ptba->versionCourante()->couts()->pluck('cout_prevu')))->toBe('105000000.00')
        ->and($nouvelle->non_planifiee)->toBeTrue()->and($ptba->fresh()->budgetInitial()->id)->toBe($photo->id);
});

it('ne fige pas un budget sans activité', function () {
    $u = $this->m->u['compta'];
    $vide = $this->ptbas->creer(['exercice_id' => $this->m->exercice->id, 'direction_id' => $this->m->direction->id, 'responsable_id' => $u->id, 'code' => 'VIDE', 'intitule' => 'Vide'], $u);
    refuse(fn () => $this->ptbas->figerBudgetInitial($vide, $u), 'au moins une activité');
});

it('refuse que les crédits descendent sous le montant engagé, sans rien écrire', function () {
    $ptba = $this->m->ptba();
    $this->m->engagement($ptba, '20000000');
    $a1 = $this->m->noeud($ptba, 'A1');
    $s = $this->m->sources;
    refuse(fn () => $this->structure->definirBudgetActivite($a1, '45000000', [$s['ETAT']->id => '10000000', $s['BM']->id => '35000000'], $this->m->u['compta']),
        'passeraient sous le montant déjà engagé');
    refuse(fn () => $this->structure->definirBudgetActivite($a1, '0', [], $this->m->u['compta']), 'sous le montant déjà engagé');
    refuse(fn () => $this->structure->retirerElement($a1, $this->m->u['compta']), 'sous le montant déjà engagé');
    expect(Argent::somme($ptba->versionCourante()->couts()->pluck('cout_prevu')))->toBe('100000000.00');
});

/* ---------- Hiérarchie et enveloppes de composante ---------- */

it('place les composantes sous le PTBA ou une composante, et les activités dans une composante', function () {
    $ptba = $this->m->ptba();
    $v = $ptba->versionCourante();
    $u = $this->m->u['compta'];
    $a1 = $this->m->noeud($ptba, 'A1')->ptba_element_id;
    refuse(fn () => $this->structure->ajouterElement($v, TypeElement::Activite, null, ['code' => 'X1', 'libelle' => 'X'], $u), 'dans une composante');
    refuse(fn () => $this->structure->ajouterElement($v, TypeElement::Activite, $a1, ['code' => 'X2', 'libelle' => 'X'], $u), 'dans une composante');
    refuse(fn () => $this->structure->ajouterElement($v, TypeElement::Composante, $a1, ['code' => 'X3', 'libelle' => 'X'], $u), 'sous le PTBA ou dans une autre composante');
    $sous = $this->structure->ajouterElement($v, TypeElement::Composante, $this->m->noeud($ptba, 'C1')->ptba_element_id, ['code' => 'C1.1', 'libelle' => 'Sous'], $u);
    expect($sous->exists)->toBeTrue()->and(array_map(fn ($c) => $c->value, TypeElement::cases()))->toBe(['composante', 'activite']);
});

it('ne laisse pas les activités dépasser le budget de leur composante, au franc près', function () {
    $ptba = $this->m->ptba('P-ENV', '100000000');
    refuse(fn () => ajouterBudget($this->m, $ptba, 'A2', '1'), 'Budget de la composante C1 dépassé');
    expect($ptba->versionCourante()->couts()->count())->toBe(2);
    $this->structure->definirBudgetComposante($this->m->noeud($ptba, 'C1'), '100000001', $this->m->u['compta']);
    expect(ajouterBudget($this->m, $ptba, 'A2', '1')->exists)->toBeTrue();
    refuse(fn () => $this->structure->definirBudgetComposante($this->m->noeud($ptba, 'C1'), '100000000', $this->m->u['compta']), 'dépassé');
    refuse(fn () => $this->structure->definirBudgetComposante($this->m->noeud($ptba, 'C1'), '', $this->m->u['compta']), 'Fixez d\'abord le budget');
});

it('exige le budget de la composante avant de budgétiser ses activités', function () {
    $ptba = $this->m->ptba();
    $v = $ptba->versionCourante();
    $u = $this->m->u['compta'];
    $c2 = $this->structure->ajouterElement($v, TypeElement::Composante, null, ['code' => 'C2', 'libelle' => 'Sans budget'], $u);
    $this->structure->ajouterElement($v, TypeElement::Activite, $c2->ptba_element_id, ['code' => 'A21', 'libelle' => 'Activité'], $u);
    refuse(fn () => ajouterBudget($this->m, $ptba, 'A21', '1000'), 'Fixez d\'abord le budget de la composante C2');
    $this->structure->definirBudgetComposante($this->m->noeud($ptba, 'C2'), '1000', $u);
    expect(ajouterBudget($this->m, $ptba, 'A21', '1000')->exists)->toBeTrue();
});

it('compte l\'enveloppe d\'une sous-composante dans celle de sa composante', function () {
    $ptba = $this->m->ptba('P-SOUS', '120000000');
    $v = $ptba->versionCourante();
    $u = $this->m->u['compta'];
    $c1 = $this->m->noeud($ptba, 'C1')->ptba_element_id;
    refuse(fn () => $this->structure->ajouterElement($v, TypeElement::Composante, $c1, ['code' => 'C1.1', 'libelle' => 'Sous', 'budget' => '20000001'], $u), 'C1 dépassé');
    $this->structure->ajouterElement($v, TypeElement::Composante, $c1, ['code' => 'C1.1', 'libelle' => 'Sous', 'budget' => '20000000'], $u);
    $this->structure->ajouterElement($v, TypeElement::Activite, $this->m->noeud($ptba, 'C1.1')->ptba_element_id, ['code' => 'AS', 'libelle' => 'Sous-activité'], $u);
    refuse(fn () => ajouterBudget($this->m, $ptba, 'AS', '20000001'), 'C1.1 dépassé');
    ajouterBudget($this->m, $ptba, 'AS', '15000000');
    $situation = collect(app(EnveloppeComposante::class)->situation($v))->keyBy(fn ($s) => $s['noeud']->code);
    expect($situation['C1']['reparti'])->toBe('120000000.00')->and($situation['C1.1']['reparti'])->toBe('15000000.00');
});

it('plafonne aussi les TDR, les marchés et leurs avenants par le budget de la composante', function () {
    $ptba = $this->m->ptba('P-EXE', '100000000');
    $u = $this->m->u['compta'];
    $a1 = $this->m->noeud($ptba, 'A1')->ptba_element_id;
    $tdrs = app(TdrService::class);
    $marches = app(MarcheService::class);
    $tdr = $tdrs->creer($ptba, $a1, ['titre' => 'Étude', 'montant' => '60000000'], $u);
    $saisie = ['objet' => 'M', 'type' => 'marche', 'mode_passation' => 'Appel d\'offres ouvert', 'exercice_id' => $this->m->exercice->id,
        'fournisseur_id' => $this->m->fournisseur->id, 'activite_element_id' => $this->m->noeud($ptba, 'A2')->ptba_element_id];
    refuse(fn () => $marches->enregistrer($saisie + ['montant' => '40000001'], $u), 'TDR et marchés totaliseraient');
    $marche = $marches->enregistrer($saisie + ['montant' => '30000000'], $u);
    refuse(fn () => $marches->avenant($marche, ['numero' => 'A1', 'montant' => '10000001', 'date_avenant' => today()->toDateString(), 'motif' => 'Complément'], $u), 'C1 dépassé');
    refuse(fn () => $tdrs->modifier($tdr, ['titre' => 'Étude', 'montant' => '70000001'], $u), 'C1 dépassé');
    refuse(fn () => $tdrs->creer($ptba, $a1, ['titre' => 'Second', 'montant' => '10000001'], $u), 'C1 dépassé');
    expect($tdr->fresh()->montant)->toBe('60000000.00')->and($marche->fresh()->plafond())->toBe('30000000.00')
        ->and(Tdr::count())->toBe(1)->and(Avenant::count())->toBe(0);
    // Un TDR annulé libère sa part de l'enveloppe.
    $tdrs->annuler($tdr, 'Mission abandonnée', $u);
    expect($tdrs->creer($ptba, $a1, ['titre' => 'Second', 'montant' => '70000000'], $u)->exists)->toBeTrue();
});

it('retire une activité avec son budget, sauf si elle porte des TDR ou des engagements', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    app(TdrService::class)->creer($ptba, $this->m->noeud($ptba, 'A1')->ptba_element_id, ['titre' => 'Étude', 'montant' => '1000000'], $u);
    refuse(fn () => $this->structure->retirerElement($this->m->noeud($ptba, 'A1'), $u), 'TDR ou des marchés');
    refuse(fn () => $this->structure->retirerElement($this->m->noeud($ptba, 'C1'), $u), 'qu\'il contient');
    $this->structure->retirerElement($this->m->noeud($ptba, 'A2'), $u);
    expect(Argent::somme($ptba->versionCourante()->couts()->pluck('cout_prevu')))->toBe('60000000.00')
        ->and($ptba->versionCourante()->credits()->count())->toBe(2);
});

/* ---------- Résultats attendus, duplication, statuts ---------- */

it('gère plusieurs résultats attendus chiffrés par activité et calcule leur taux d\'atteinte, plafonné à 100 %', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $a1 = $this->m->noeud($ptba, 'A1')->ptba_element_id;
    $second = $this->structure->enregistrerIndicateur($ptba->versionCourante(), $a1, ['libelle' => 'Guides', 'unite' => 'guides', 'cible' => '4'], [], $u);
    $suivi = app(SuiviPhysiqueService::class);
    $premier = Indicateur::where('ptba_id', $ptba->id)->where('libelle', 'Personnes formées')->first();
    $suivi->realiser($premier, ['quantite' => '150', 'date_effective' => $this->m->jour('04-01')], $u);
    $suivi->realiser($second, ['quantite' => '1', 'date_effective' => $this->m->jour('04-01')], $u);
    $activites = $suivi->activites($ptba->versionCourante());
    $ligneA1 = $activites->firstWhere('noeud.code', 'A1');
    expect($ligneA1['indicateurs'])->toHaveCount(2)->and($ligneA1['indicateurs']->pluck('taux')->sort()->values()->all())->toBe(['25.00', '100.00'])
        ->and($ligneA1['taux'])->toBe('62.50')
        ->and($activites->firstWhere('noeud.code', 'A2')['taux'])->toBeNull() // sans résultat attendu : exclue
        ->and($suivi->tauxGlobal($activites))->toBe('62.50');
});

it('duplique un PTBA, sous-composantes comprises, sans reprendre aucune exécution', function () {
    $ptba = $this->m->ptba('P-DUP', '120000000');
    $u = $this->m->u['compta'];
    $this->structure->ajouterElement($ptba->versionCourante(), TypeElement::Composante, $this->m->noeud($ptba, 'C1')->ptba_element_id, ['code' => 'C1.1', 'libelle' => 'Sous', 'budget' => '5000000'], $u);
    $this->m->engagement($ptba, '5000000');
    app(SuiviPhysiqueService::class)->realiser(Indicateur::where('ptba_id', $ptba->id)->first(), ['quantite' => '20', 'date_effective' => $this->m->jour('04-01')], $u);
    $annee = $this->m->exercice->annee + 1;
    $suivant = Exercice::create(['annee' => $annee, 'date_debut' => "$annee-01-01", 'date_fin' => "$annee-12-31", 'statut' => 'preparation']);
    $copie = $this->ptbas->dupliquer($ptba, $suivant, 'COPIE', $u);
    $version = $copie->versionCourante();
    $noeuds = ElementVersion::where('ptba_version_id', $version->id)->get()->keyBy('code');
    expect(Engagement::where('ptba_id', $copie->id)->count())->toBe(0)
        ->and(Realisation::whereIn('indicateur_id', Indicateur::where('ptba_id', $copie->id)->pluck('id'))->count())->toBe(0)
        ->and(Argent::somme($version->credits->pluck('montant')))->toBe('100000000.00')
        ->and($noeuds['C1']->budget)->toBe('120000000.00')
        ->and($noeuds['C1.1']->parent_element_id)->toBe($noeuds['C1']->ptba_element_id)
        ->and($noeuds['A1']->date_debut->year)->toBe($annee);
});

it('refuse les transitions de statut non prévues', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    refuse(fn () => $this->ptbas->changerStatut($ptba, StatutPtba::Archive, $u), 'Transition interdite');
    $this->ptbas->changerStatut($ptba, StatutPtba::Cloture, $u);
    refuse(fn () => $this->structure->definirBudget($ptba->versionCourante(), '1', [], $u), 'ne se modifie plus');
    $this->ptbas->changerStatut($ptba->fresh(), StatutPtba::Archive, $u);
    expect($ptba->fresh()->statut)->toBe(StatutPtba::Archive);
});

it('réserve la saisie du PTBA au comptable et à l\'administrateur', function () {
    $ptba = $this->m->ptba();
    $d = $this->m->u['directeur'];
    refuse(fn () => $this->structure->definirBudget($ptba->versionCourante(), '1', [], $d), 'pas le droit');
    refuse(fn () => $this->ptbas->figerBudgetInitial($ptba, $d), 'pas le droit');
    refuse(fn () => $this->ptbas->changerStatut($ptba, StatutPtba::Cloture, $d), 'pas le droit');
    $this->ptbas->figerBudgetInitial($ptba, $this->m->u['admin']);
});

it('retire un résultat attendu saisi à tort, sauf s\'il porte des réalisations', function () {
    $ptba = $this->m->ptba();
    $u = $this->m->u['compta'];
    $a1 = $this->m->noeud($ptba, 'A1')->ptba_element_id;
    $premier = Indicateur::where('ptba_id', $ptba->id)->first();
    $erreur = $this->structure->enregistrerIndicateur($ptba->versionCourante(), $a1, ['libelle' => 'Saisi à tort', 'unite' => 'u', 'cible' => '3'], [], $u);
    $suivi = app(SuiviPhysiqueService::class);
    $r = $suivi->realiser($premier, ['quantite' => '10', 'date_effective' => $this->m->jour('04-01')], $u);
    refuse(fn () => $this->structure->retirerIndicateur($ptba->versionCourante(), $premier, $u), 'annulez-les d\'abord');
    $this->structure->retirerIndicateur($ptba->versionCourante(), $erreur, $u);
    expect($suivi->activites($ptba->versionCourante())->firstWhere('noeud.code', 'A1')['indicateurs'])->toHaveCount(1);
    $suivi->annuler($r, 'Saisie erronée', $u);
    $this->structure->retirerIndicateur($ptba->versionCourante(), $premier->fresh(), $u);
    expect($suivi->activites($ptba->versionCourante())->firstWhere('noeud.code', 'A1')['indicateurs'])->toHaveCount(0);
});
