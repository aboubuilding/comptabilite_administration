<?php

use App\Enums\StatutOperation;
use App\Enums\StatutPtba;
use App\Models as M;
use App\Models\JournalAudit;
use App\Repositories\Interfaces\SituationRepositoryInterface;
use App\Services\Circuits\CircuitService;
use App\Services\ControleCredits;
use App\Services\Execution\DepenseService;
use App\Services\Execution\MobilisationService;
use App\Services\LigneHorsService;
use App\Services\MarcheService;
use App\Services\PieceJointeService;
use App\Services\Ptba\PtbaService;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\Monde;

/*
 * Lot 6a : la dépense suit les phases de son circuit (par défaut Ordonnancement → Engagement → Décaissement).
 * Seul le décaissement consomme les crédits ; une phase ne dépasse jamais ce qui est validé dans la précédente ;
 * validation facultative par phase (l'auteur ne valide pas) ; pièces exigées par la phase ; corrections datées.
 */

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba(); // ligne A1 : État 25 M, BM 35 M
    $this->dep = app(DepenseService::class);
});

function dispo(Monde $m, $ptba): string
{
    $m->activer();

    return app(ControleCredits::class)->disponible($m->ligne($ptba)->id, $m->sources['ETAT']->id);
}

/** Validé de la ligne A1 × État, par mesure (engage, mandate, paye). */
function mesures(Monde $m, $ptba): array
{
    $m->activer();
    $l = app(SituationRepositoryInterface::class)->lignes(['ptba_id' => $ptba->id])
        ->first(fn ($l) => $l['ligne_id'] === $m->ligne($ptba)->id && $l['source_id'] === $m->sources['ETAT']->id);

    return ['engage' => $l['engage'], 'mandate' => $l['mandate'], 'paye' => $l['paye']];
}

/** Publie une version du circuit par défaut avec les réglages donnés par type de phase. */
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

function fichierPdf(string $nom = 'piece.pdf'): UploadedFile
{
    $chemin = tempnam(sys_get_temp_dir(), 'pj');
    file_put_contents($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");

    return new UploadedFile($chemin, $nom, 'application/pdf', null, true);
}

/* ---------- Règle des crédits ---------- */

it('ne consomme les crédits qu\'au décaissement, et les rend à l\'annulation sans rien effacer', function () {
    expect(dispo($this->m, $this->ptba))->toBe('25000000.00');
    $op = $this->m->depense($this->ptba, '10000000');
    $this->m->saisir($op, 'engagement', '10000000');
    // Ordonnancement et engagement ne réduisent pas le disponible.
    expect(dispo($this->m, $this->ptba))->toBe('25000000.00')
        ->and(mesures($this->m, $this->ptba))->toBe(['engage' => '10000000.00', 'mandate' => '10000000.00', 'paye' => '0.00']);
    $p = $this->m->payer($op, '4000000');
    expect(dispo($this->m, $this->ptba))->toBe('21000000.00');
    $annulation = $this->dep->corriger($p, 'annulation', ['date_evenement' => $this->m->jour('04-02'), 'motif' => 'Paiement erroné'], $this->m->u['compta']);
    expect(dispo($this->m, $this->ptba))->toBe('25000000.00')
        ->and($annulation->montant)->toBe('-4000000.00')
        ->and($p->fresh()->montant)->toBe('4000000.00')
        ->and(M\Evenement::where('operation_id', $op->id)->count())->toBe(4);
});

it('borne la première phase par le disponible au franc près, sans le réduire, et source par source', function () {
    $this->m->depense($this->ptba, '25000000');
    // Une deuxième dépense du même montant passe : la première ne réserve rien.
    $this->m->depense($this->ptba, '25000000');
    refuse(fn () => $this->m->depense($this->ptba, '25000001'), 'Crédits insuffisants');
    // Les 35 M de la Banque mondiale ne servent pas une dépense sur l'État.
    $op = $this->m->depense($this->ptba, '20000000');
    $this->m->saisir($op, 'engagement', '20000000');
    $this->m->payer($op, '20000000');
    refuse(fn () => $this->m->depense($this->ptba, '5000001'), 'disponible 5 000 000');
    expect($this->m->depense($this->ptba, '5000000', ['source_id' => $this->m->sources['BM']->id])->source_id)->toBe($this->m->sources['BM']->id);
});

it('ne laisse jamais une phase dépasser ce qui est validé dans la précédente', function () {
    $op = $this->m->depense($this->ptba, '10000000');
    refuse(fn () => $this->m->payer($op, '1'), 'dépasseraient les 0');
    refuse(fn () => $this->m->saisir($op, 'engagement', '10000001'), 'dépasseraient les 10 000 000');
    $this->m->saisir($op, 'engagement', '6000000');
    $this->m->saisir($op, 'engagement', '4000000');
    refuse(fn () => $this->m->saisir($op, 'engagement', '1'), 'Engagement');
    $this->m->payer($op, '7000000');
    refuse(fn () => $this->m->payer($op, '3000001'), 'Décaissement');
    expect($this->m->payer($op, '3000000')->statut)->toBe('valide')
        ->and($this->dep->phases($op)->pluck('valide')->all())->toBe(['10000000.00', '10000000.00', '10000000.00']);
});

it('refuse le décaissement qui dépasserait le disponible, même quand chaque dépense est engagée', function () {
    $a = $this->m->depense($this->ptba, '20000000');
    $b = $this->m->depense($this->ptba, '20000000');
    $this->m->saisir($a, 'engagement', '20000000');
    $this->m->saisir($b, 'engagement', '20000000');
    $this->m->payer($a, '20000000');
    refuse(fn () => $this->m->payer($b, '20000000'), 'Crédits insuffisants');
    expect($this->m->payer($b, '5000000')->montant)->toBe('5000000.00')
        ->and(dispo($this->m, $this->ptba))->toBe('0.00');
});

it('contrôle les dates : pas de date future, pas avant la phase précédente', function () {
    $op = $this->m->depense($this->ptba, '1000000', ['date_evenement' => $this->m->jour('03-01')]);
    refuse(fn () => $this->m->saisir($op, 'engagement', '1000', ['date_evenement' => today()->addDay()->toDateString()]), 'future');
    if ($this->m->jour('02-01') < $this->m->jour('03-01')) {
        refuse(fn () => $this->m->saisir($op, 'engagement', '1000', ['date_evenement' => $this->m->jour('02-01')]), 'précéder');
    }
    refuse(fn () => $this->m->depense($this->ptba, '1000', ['date_evenement' => ($this->m->exercice->annee - 1).'-12-31']), 'exercice');
});

/* ---------- Validation facultative et pièces ---------- */

it('met en attente la saisie d\'une phase à valider : elle réserve, ne compte pas, et son auteur ne la valide pas', function () {
    reglerCircuit($this->m, ['decaissement' => ['validation_requise' => true]]);
    $op = $this->m->depense($this->ptba, '10000000');
    $this->m->saisir($op, 'engagement', '10000000');
    $p = $this->m->payer($op, '6000000');
    expect($p->statut)->toBe('en_attente')
        ->and(dispo($this->m, $this->ptba))->toBe('19000000.00')               // réservé
        ->and(mesures($this->m, $this->ptba)['paye'])->toBe('0.00');          // non compté
    refuse(fn () => $this->dep->valider($p, $this->m->u['compta']), 'auteur');
    refuse(fn () => $this->dep->valider($p, $this->m->u['directeur']), 'pas le droit');
    // Une saisie en attente plafonne aussi la suivante : 6 M réservés + 5 M > 10 M engagés.
    refuse(fn () => $this->m->payer($op, '5000000'), 'Décaissement');
    $this->dep->valider($p, $this->m->u['admin']);
    expect($p->fresh()->statut)->toBe('valide')->and($p->fresh()->valide_par)->toBe($this->m->u['admin']->id)
        ->and(mesures($this->m, $this->ptba)['paye'])->toBe('6000000.00')
        ->and(JournalAudit::where('objet_type', 'Evenement')->where('objet_id', $p->id)->pluck('action'))->toContain('validation');

    // Rejet motivé : la réservation est libérée.
    $r = $this->m->payer($op, '4000000');
    refuse(fn () => $this->dep->rejeter($r, $this->m->u['admin'], 'non'), 'motif');
    $this->dep->rejeter($r, $this->m->u['admin'], 'Pièce de paiement illisible');
    expect($r->fresh()->statut)->toBe('rejete')->and(dispo($this->m, $this->ptba))->toBe('19000000.00');
    refuse(fn () => $this->dep->valider($r->fresh(), $this->m->u['admin']), 'pas en attente');

    // Retrait et modification : réservés à l'auteur, tant que la saisie attend.
    $w = $this->m->payer($op, '1000000');
    refuse(fn () => $this->dep->retirer($w, $this->m->u['admin']), 'auteur');
    $this->dep->modifierEnAttente($w, $this->m->saisiePaiement('2000000'), $this->m->u['compta']);
    expect($w->fresh()->montant)->toBe('2000000.00')->and(dispo($this->m, $this->ptba))->toBe('17000000.00');
    $this->dep->retirer($w, $this->m->u['compta']);
    expect($w->fresh()->statut)->toBe('retire')->and(dispo($this->m, $this->ptba))->toBe('19000000.00');
});

it('exige les pièces prévues par la phase, et seulement elles', function () {
    reglerCircuit($this->m, ['engagement' => ['pieces_requises' => ['facture']]]);
    $op = $this->m->depense($this->ptba, '1000000');
    refuse(fn () => $this->m->saisir($op, 'engagement', '1000000'), 'exige la pièce : Facture');
    expect(M\Evenement::where('operation_id', $op->id)->count())->toBe(1);
    $this->m->activer();
    $ev = $this->dep->saisir($op, $this->m->phase($op, 'engagement'), ['montant' => '1000000', 'date_evenement' => $this->m->jour('03-01')],
        $this->m->u['compta'], ['facture' => fichierPdf('facture.pdf')]);
    expect($ev->aPiece('facture'))->toBeTrue();
    // La seule pièce exigée ne se retire pas.
    refuse(fn () => app(PieceJointeService::class)->retirer($ev->pieces()->first(), $this->m->u['compta']), 'exigée');
    // Le décaissement n'exige rien.
    expect($this->m->payer($op, '1000000')->statut)->toBe('valide');
});

it('applique à une dépense la version du circuit figée à son lancement', function () {
    $ancienne = $this->m->depense($this->ptba, '1000000');
    reglerCircuit($this->m, ['engagement' => ['validation_requise' => true]]);
    $nouvelle = $this->m->depense($this->ptba, '1000000');
    expect($nouvelle->circuit_version_id)->not->toBe($ancienne->circuit_version_id)
        ->and($this->m->saisir($ancienne, 'engagement', '1000000')->statut)->toBe('valide')
        ->and($this->m->saisir($nouvelle, 'engagement', '1000000')->statut)->toBe('en_attente');
});

/* ---------- Corrections ---------- */

it('rectifie ou annule une saisie à sa propre date, sans descendre sous la phase suivante', function () {
    $u = $this->m->u['compta'];
    $op = $this->m->depense($this->ptba, '10000000');
    $ordo = M\Evenement::where('operation_id', $op->id)->firstOrFail();
    $this->m->saisir($op, 'engagement', '8000000');
    refuse(fn () => $this->dep->corriger($ordo, 'rectification', ['montant' => '7000000', 'date_evenement' => $this->m->jour('05-01'), 'motif' => 'Révision'], $u), 'dépasseraient');
    refuse(fn () => $this->dep->corriger($ordo, 'rectification', ['montant' => '9000000', 'date_evenement' => $this->m->jour('05-01'), 'motif' => 'x'], $u), 'motif');
    if ($this->m->jour('01-15') < $ordo->date_evenement->toDateString()) {
        refuse(fn () => $this->dep->corriger($ordo, 'rectification', ['montant' => '9000000', 'date_evenement' => $this->m->jour('01-15'), 'motif' => 'Révision'], $u), 'précéder');
    }
    $r = $this->dep->corriger($ordo, 'rectification', ['montant' => '9000000', 'date_evenement' => $this->m->jour('05-01'), 'motif' => 'Reliquat libéré'], $u);
    expect($r->montant)->toBe('-1000000.00')->and($r->evenement_origine_id)->toBe($ordo->id)
        ->and($this->dep->netSaisie($ordo))->toBe('9000000.00')
        ->and(mesures($this->m, $this->ptba)['mandate'])->toBe('9000000.00');
    // L'annulation porte sur le montant net ; une saisie annulée ne s'annule pas deux fois.
    $eng = M\Evenement::where('operation_id', $op->id)->where('type_phase', 'engagement')->firstOrFail();
    $this->dep->corriger($eng, 'annulation', ['date_evenement' => $this->m->jour('05-02'), 'motif' => 'Engagement erroné'], $u);
    refuse(fn () => $this->dep->corriger($eng->fresh(), 'annulation', ['date_evenement' => $this->m->jour('05-03'), 'motif' => 'Encore'], $u), 'déjà annulée');
    expect(mesures($this->m, $this->ptba)['engage'])->toBe('0.00')
        ->and(JournalAudit::where('objet_type', 'Evenement')->where('objet_id', $eng->id)->pluck('action'))->toContain('annulation');
});

/* ---------- Marché, TDR, références, doublons ---------- */

it('plafonne le décaissement au marché augmenté de ses avenants', function () {
    $u = $this->m->u['compta'];
    $marches = app(MarcheService::class);
    $marche = $marches->enregistrer(['objet' => 'Formation', 'type' => 'marche', 'mode_passation' => 'Demande de cotation', 'exercice_id' => $this->m->exercice->id,
        'fournisseur_id' => $this->m->fournisseur->id, 'ligne_budgetaire_id' => $this->m->ligne($this->ptba)->id, 'montant' => '5000000', 'date_signature' => $this->m->jour('01-10')], $u);
    foreach ([1, 2, 3, 4] as $n) {
        $marches->etape($marche->refresh(), ['date_etape' => $this->m->jour('01-0'.$n), 'reference' => "PV-$n"], $u);
    }
    // L'ordonnancement et l'engagement peuvent dépasser le marché : seul le décaissement est plafonné.
    $op = $this->m->depense($this->ptba, '7000000', ['marche_id' => $marche->id]);
    $this->m->saisir($op, 'engagement', '7000000');
    refuse(fn () => $this->m->payer($op, '5000001'), 'Plafond du marché');
    $this->m->payer($op, '5000000');
    $marches->avenant($marche->refresh(), ['numero' => 'AV1', 'montant' => '2000000', 'date_avenant' => $this->m->jour('03-15'), 'motif' => 'Extension'], $u);
    expect($this->m->payer($op, '2000000')->statut)->toBe('valide');
    refuse(fn () => $marches->avenant($marche->refresh(), ['numero' => 'AV2', 'montant' => '-1', 'date_avenant' => $this->m->jour('03-16'), 'motif' => 'Réduction'], $u), 'décaissé');
});

it('attribue des références uniques et séquentielles, et ne crée pas de doublon sur double envoi', function () {
    $a = $this->m->depense($this->ptba, '1000', ['jeton' => 'jeton-1']);
    $b = $this->m->depense($this->ptba, '1000', ['jeton' => 'jeton-1']);
    $c = $this->m->depense($this->ptba, '1000');
    $annee = substr($this->m->jour('02-01'), 0, 4);
    expect($b->id)->toBe($a->id)->and($a->reference)->toBe("DEP-$annee-000001")->and($c->reference)->toBe("DEP-$annee-000002");
    $e1 = $this->m->saisir($a, 'engagement', '1000', ['jeton' => 'jeton-e']);
    expect($this->m->saisir($a, 'engagement', '1000', ['jeton' => 'jeton-e'])->id)->toBe($e1->id)
        ->and(M\Evenement::where('operation_id', $a->id)->count())->toBe(2);
});

it('rend le double paiement impossible, même en SQL direct', function () {
    $op = $this->m->depense($this->ptba, '10000000');
    $this->m->saisir($op, 'engagement', '10000000');
    $p = $this->m->payer($op, '4000000', 'VIR-77');
    refuse(fn () => $this->m->payer($op, '4000000', 'VIR-77'), 'déjà utilisée');
    expect(fn () => DB::table('evenements')->insert(collect((array) DB::table('evenements')->find($p->id))
        ->except(['id', 'transaction_active'])->merge(['jeton' => null])->all()))
        ->toThrow(UniqueConstraintViolationException::class);
    refuse(fn () => $this->m->payer($op, '1000', null, ['mode_paiement' => 'virement', 'reference_transaction' => '']), 'référence de la transaction');
    refuse(fn () => $this->m->payer($op, '1000', null, ['mode_paiement' => 'especes']), 'caisse');
});

/* ---------- Règles transversales ---------- */

it('n\'autorise aucune suppression physique d\'une dépense ou d\'une saisie, même en SQL direct', function () {
    $op = $this->m->depense($this->ptba, '1000');
    expect(fn () => DB::table('evenements')->where('operation_id', $op->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('operations')->where('id', $op->id)->delete())->toThrow(QueryException::class);
});

it('réserve la saisie au comptable et à l\'administrateur ; le directeur consulte', function () {
    $op = $this->m->depense($this->ptba, '1000000');
    $ev = M\Evenement::where('operation_id', $op->id)->firstOrFail();
    $d = $this->m->u['directeur'];
    refuse(fn () => $this->m->depense($this->ptba, '1000', [], $d), 'pas le droit');
    refuse(fn () => $this->m->saisir($op, 'engagement', '1000', [], $d), 'pas le droit');
    refuse(fn () => $this->dep->corriger($ev, 'annulation', ['date_evenement' => $this->m->jour('05-01'), 'motif' => 'Tentative'], $d), 'pas le droit');
    refuse(fn () => $this->dep->modifierInformations($op, ['objet' => 'Autre'], $d), 'pas le droit');
    $this->dep->corriger($ev, 'annulation', ['date_evenement' => $this->m->jour('05-01'), 'motif' => 'Annulation par l\'administrateur'], $this->m->u['admin']);
    expect($this->dep->netSaisie($ev))->toBe('0.00');
});

it('garde le journal d\'audit en ajout seul, y compris en SQL direct', function () {
    $op = $this->m->depense($this->ptba, '1000');
    $this->dep->corriger(M\Evenement::where('operation_id', $op->id)->firstOrFail(), 'annulation', ['date_evenement' => $this->m->jour('05-01'), 'motif' => 'Erreur de saisie'], $this->m->u['compta']);
    $ligne = DB::table('journaux_audit')->where('organisation_id', $this->m->org->id)->latest('id')->first();
    expect(fn () => DB::table('journaux_audit')->where('id', $ligne->id)->update(['action' => 'x']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('journaux_audit')->where('id', $ligne->id)->delete())->toThrow(QueryException::class)
        ->and(JournalAudit::where('organisation_id', $this->m->org->id)->pluck('action'))->toContain('creation', 'annulation');
});

it('masque les coordonnées bancaires dans le journal et les chiffre en base', function () {
    $this->m->fournisseur->update(['compte_bancaire' => 'TG53-SECRET-123']);
    expect(DB::table('fournisseurs')->where('id', $this->m->fournisseur->id)->value('compte_bancaire'))->not->toContain('SECRET');
    expect(DB::table('journaux_audit')->whereRaw("CAST(apres AS CHAR) LIKE '%SECRET%'")->count())->toBe(0);
});

it('refuse toute saisie sur un PTBA clôturé, jusqu\'à sa réouverture motivée', function () {
    $u = $this->m->u['compta'];
    $op = $this->m->depense($this->ptba, '1000000');
    $ev = M\Evenement::where('operation_id', $op->id)->firstOrFail();
    $ptbas = app(PtbaService::class);
    $ptbas->changerStatut($this->ptba->fresh(), StatutPtba::Cloture, $u);
    refuse(fn () => $this->m->depense($this->ptba, '1000'), 'aucune saisie');
    refuse(fn () => $this->m->saisir($op, 'engagement', '1000'), 'aucune saisie');
    refuse(fn () => $this->dep->corriger($ev, 'annulation', ['date_evenement' => $this->m->jour('05-01'), 'motif' => 'Erreur de saisie'], $u), 'aucune saisie');
    refuse(fn () => $ptbas->changerStatut($this->ptba->fresh(), StatutPtba::EnCours, $u), 'motivée');
    $ptbas->changerStatut($this->ptba->fresh(), StatutPtba::EnCours, $u, 'Régularisation de fin d\'année');
    expect($this->m->saisir($op, 'engagement', '1000')->statut)->toBe('valide');
});

it('enregistre et corrige les mobilisations sans bloquer les décaissements', function () {
    $u = $this->m->u['compta'];
    $mobilisation = $this->m->mobiliser('ETAT', '2000000', $this->ptba);
    app(MobilisationService::class)->modifier($mobilisation, ['source_id' => $this->m->sources['ETAT']->id, 'ptba_id' => $this->ptba->id,
        'montant' => '2500000', 'date_mobilisation' => $this->m->jour('01-16')], $u);
    expect($mobilisation->fresh()->montant)->toBe('2500000.00');
    $this->m->depensePayee($this->ptba, '10000000');
    app(MobilisationService::class)->annuler($mobilisation, $u, 'Avis erroné');
    expect($mobilisation->fresh()->statut)->toBe(StatutOperation::Annule);
});

it('suit le circuit hors PIP pour une dépense hors PTBA', function () {
    $u = $this->m->u['compta'];
    $categorie = M\CategorieDepense::create(['code' => 'FONCT', 'libelle' => 'Fonctionnement']);
    $ligne = app(LigneHorsService::class)->enregistrer(['exercice_id' => $this->m->exercice->id, 'code' => 'HP-1', 'libelle' => 'Fonctionnement',
        'categorie_depense_id' => $categorie->id, 'direction_id' => $this->m->direction->id, 'credits' => [$this->m->sources['ETAT']->id => '3000000']], $u);
    $op = $this->dep->lancer(['ligne_budgetaire_id' => $ligne->id, 'source_id' => $this->m->sources['ETAT']->id, 'montant' => '2000000',
        'date_evenement' => $this->m->jour('02-01'), 'objet' => 'Fournitures', 'beneficiaire' => 'Papeterie'], $u);
    expect($op->rattachement)->toBe('hors_ptba')->and(substr($op->reference, 0, 3))->toBe('DHP')
        ->and($op->circuitVersion->circuit->code)->toBe('HORS-PIP');
    refuse(fn () => $this->dep->lancer(['ligne_budgetaire_id' => $ligne->id, 'source_id' => $this->m->sources['ETAT']->id, 'montant' => '3000001',
        'date_evenement' => $this->m->jour('02-01'), 'objet' => 'Trop', 'beneficiaire' => 'X'], $u), 'Crédits insuffisants');
});

/* ---------- Écrans (AJAX) et isolation ---------- */

it('lance une dépense, saisit et valide une phase en AJAX, erreurs sous les champs', function () {
    reglerCircuit($this->m, ['engagement' => ['validation_requise' => true]]);
    $credit = $this->m->ligne($this->ptba)->id.':'.$this->m->sources['ETAT']->id;
    $this->actingAs($this->m->u['compta']);
    $this->get('/depenses/creer')->assertOk()->assertSee('Première saisie : Ordonnancement');
    $this->postJson('/depenses', ['credit' => $credit, 'objet' => 'Achat'])->assertStatus(422)->assertJsonValidationErrors(['montant', 'date_evenement']);
    $r = $this->postJson('/depenses', ['credit' => $credit, 'objet' => 'Achat AJAX', 'beneficiaire' => 'Fournisseur', 'montant' => '1 500 000', 'date_evenement' => $this->m->jour('02-01')])->assertOk();
    $this->m->activer();
    $op = M\Operation::where('objet', 'Achat AJAX')->firstOrFail();
    expect($r->json('redirection'))->toBe(route('depenses.show', $op));
    $this->get('/depenses/'.$op->id)->assertOk()->assertSee($op->reference);
    $this->m->activer();
    $phase = $this->m->phase($op, 'engagement');
    $this->postJson("/depenses/{$op->id}/phases/{$phase->id}", ['montant' => '1500000', 'date_evenement' => $this->m->jour('03-01')])->assertOk()->assertJsonFragment(['message' => 'Engagement : saisie enregistrée, en attente de validation.']);
    $this->m->activer();
    $ev = M\Evenement::where('operation_id', $op->id)->where('type_phase', 'engagement')->firstOrFail();
    $this->postJson("/saisies/{$ev->id}/valider")->assertStatus(422);
    $this->actingAs($this->m->u['admin'])->get('/depenses?a_valider=1&exercice_id=tous')->assertOk()->assertSee($op->reference);
    $this->postJson("/saisies/{$ev->id}/valider")->assertOk();
    $this->m->activer();
    expect($ev->fresh()->statut)->toBe('valide');
});

it('cloisonne les dépenses par organisation', function () {
    $op = $this->m->depense($this->ptba, '1000000');
    $ev = M\Evenement::where('operation_id', $op->id)->firstOrFail();
    $autre = Monde::creer();
    $this->actingAs($autre->u['admin']);
    $this->get('/depenses/'.$op->id)->assertNotFound();
    $this->postJson("/saisies/{$ev->id}/corriger/annulation", ['date_evenement' => $autre->jour('05-01'), 'motif' => 'Intrusion'])->assertNotFound();
    $this->get('/depenses')->assertOk()->assertDontSee($op->reference);
    $autre->activer();
    expect(M\Operation::count())->toBe(0)->and(M\Evenement::count())->toBe(0);
    Tenant::pour($this->m->org->id, fn () => expect(M\Evenement::find($ev->id)->montant)->toBe('1000000.00'));
});
