<?php

use App\Enums\StatutOperation;
use App\Enums\StatutPtba;
use App\Models\Engagement;
use App\Models\JournalAudit;
use App\Services\ControleCredits;
use App\Services\Execution\DecaissementService;
use App\Services\Execution\DegagementService;
use App\Services\Execution\EngagementService;
use App\Services\Execution\MandatementService;
use App\Services\Execution\MobilisationService;
use App\Services\MarcheService;
use App\Services\Ptba\PtbaService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Monde;

beforeEach(function () {
    $this->m = Monde::creer();
    $this->ptba = $this->m->ptba(); // ligne L1 : État 25 M, BM 35 M
    $this->eng = app(EngagementService::class);
    $this->mdt = app(MandatementService::class);
    $this->pai = app(DecaissementService::class);
});

function dispo(Monde $m, $ptba): string
{
    return app(ControleCredits::class)->disponible($m->ligne($ptba)->id, $m->sources['ETAT']->id);
}

/* ---------- Engagements ---------- */

it('compte la saisie dès son enregistrement et libère les crédits à l\'annulation, sans rien effacer', function () {
    $e = $this->m->engagement($this->ptba, '10000000');
    expect($e->statut)->toBe(StatutOperation::Valide)->and(dispo($this->m, $this->ptba))->toBe('15000000.00');
    refuse(fn () => $this->eng->annuler($e, $this->m->u['compta'], 'non'), 'motif');
    $this->eng->annuler($e, $this->m->u['compta'], 'Doublon de saisie');
    expect(dispo($this->m, $this->ptba))->toBe('25000000.00')
        ->and(Engagement::find($e->id)->motif_annulation)->toBe('Doublon de saisie');
    refuse(fn () => $this->eng->modifier($e->fresh(), $this->m->saisieEngagement($e), $this->m->u['compta']), 'annulée ne se modifie plus');
    refuse(fn () => $this->eng->annuler($e->fresh(), $this->m->u['compta'], 'Seconde fois'), 'déjà annulée');
});

it('refuse un dépassement de crédits, au franc près', function () {
    $this->m->engagement($this->ptba, '24999999.99');
    refuse(fn () => $this->m->engagement($this->ptba, '0.02'), 'Crédits insuffisants');
    expect($this->m->engagement($this->ptba, '0.01')->statut)->toBe(StatutOperation::Valide)->and(Engagement::count())->toBe(2);
});

it('ne puise pas dans les crédits d\'une autre source', function () {
    refuse(fn () => $this->m->engagement($this->ptba, '1000', ['source_id' => $this->m->sources['UE']->id]), 'Crédits insuffisants');
});

it('revérifie les plafonds à la correction, qui laisse la saisie intacte si elle est refusée', function () {
    $e = $this->m->engagement($this->ptba, '10000000');
    $this->m->engagement($this->ptba, '10000000');
    refuse(fn () => $this->eng->modifier($e, $this->m->saisieEngagement($e, ['montant' => '15000000.01']), $this->m->u['compta']), 'Crédits insuffisants');
    expect($e->fresh()->montant)->toBe('10000000.00');
    $this->eng->modifier($e, $this->m->saisieEngagement($e, ['montant' => '15000000']), $this->m->u['compta']);
    expect($e->fresh()->montant)->toBe('15000000.00')->and(dispo($this->m, $this->ptba))->toBe('0.00');
    // La valeur précédente reste lisible dans le journal.
    expect(JournalAudit::where('objet_type', 'Engagement')->where('objet_id', $e->id)->whereRaw("CAST(avant AS CHAR) LIKE '%10000000.00%'")->exists())->toBeTrue();
});

it('ne crée pas de doublon sur double envoi du formulaire', function () {
    $a = $this->m->engagement($this->ptba, '1000000', ['jeton' => 'jeton-1']);
    $b = $this->m->engagement($this->ptba, '1000000', ['jeton' => 'jeton-1']);
    expect($b->id)->toBe($a->id)->and(Engagement::count())->toBe(1);
});

it('attribue des références uniques et séquentielles', function () {
    $refs = collect(range(1, 3))->map(fn () => $this->m->engagement($this->ptba, '1000')->reference);
    expect($refs->unique())->toHaveCount(3)->and($refs[2])->toEndWith('000003');
});

it('respecte le plafond du marché augmenté de ses avenants', function () {
    $service = app(MarcheService::class);
    $u = $this->m->u['compta'];
    $marche = $service->enregistrer(['objet' => 'Travaux', 'type' => 'marche', 'mode_passation' => 'Demande de cotation', 'exercice_id' => $this->m->exercice->id,
        'fournisseur_id' => $this->m->fournisseur->id, 'montant' => '5000000'], $u);
    refuse(fn () => $this->m->engagement($this->ptba, '1000000', ['marche_id' => $marche->id]), 'pas attribué');
    foreach (range(1, 3) as $n) {
        $service->etape($marche, ['date_etape' => $this->m->jour("01-0$n")], $u);
    }
    $this->m->engagement($this->ptba, '4000000', ['marche_id' => $marche->id]);
    refuse(fn () => $this->m->engagement($this->ptba, '1500000', ['marche_id' => $marche->id]), 'Plafond du marché');
    $service->avenant($marche->fresh(), ['numero' => 'A1', 'montant' => '500000', 'date_avenant' => $this->m->jour('02-01'), 'motif' => 'Complément'], $u);
    expect($this->m->engagement($this->ptba, '1500000', ['marche_id' => $marche->id])->statut)->toBe(StatutOperation::Valide);
    refuse(fn () => $service->avenant($marche->fresh(), ['numero' => 'A2', 'montant' => '-100000', 'date_avenant' => $this->m->jour('02-02'), 'motif' => 'Réduction'], $u), 'sous le montant engagé');
});

it('dégage le reliquat sans descendre sous le mandaté, et revérifie les crédits si le dégagement est annulé', function () {
    $u = $this->m->u['compta'];
    $e = $this->m->engagement($this->ptba, '10000000');
    $this->m->mandat($e, '7000000');
    $s = app(DegagementService::class);
    refuse(fn () => $s->creer($e, ['montant' => '3000001', 'motif' => 'Reliquat'], $u), 'reliquat non mandaté');
    $d = $s->creer($e, ['montant' => '3000000', 'motif' => 'Reliquat'], $u);
    refuse(fn () => $this->m->mandat($e, '1'), 'reste à mandater');
    expect(dispo($this->m, $this->ptba))->toBe('18000000.00')->and($this->eng->situation($e->fresh())['net'])->toBe('7000000.00');
    $this->m->engagement($this->ptba, '18000000');
    refuse(fn () => $s->annuler($d, $u, 'Dégagement saisi à tort'), 'Crédits insuffisants');
    expect($d->fresh()->statut)->toBe(StatutOperation::Valide);
});

/* ---------- Mandatements ---------- */

it('exige un engagement non annulé et un service fait renseigné, sans pièce obligatoire', function () {
    $annule = $this->m->engagement($this->ptba, '1000000');
    $this->eng->annuler($annule, $this->m->u['compta'], 'Erreur de saisie');
    refuse(fn () => $this->m->mandat($annule->fresh(), '500000'), 'annulé');
    $e = $this->m->engagement($this->ptba, '2000000');
    refuse(fn () => $this->mdt->creer($e, ['montant' => '1', 'date_mandat' => $this->m->jour('03-01')], $this->m->u['compta']), 'service fait');
    expect($this->m->mandat($e, '500000')->statut)->toBe(StatutOperation::Valide);
});

it('garde le cumul des mandats inférieur ou égal à l\'engagement', function () {
    $e = $this->m->engagement($this->ptba, '10000000');
    $this->m->mandat($e, '6000000');
    $this->m->mandat($e, '3000000');
    refuse(fn () => $this->m->mandat($e, '1000000.01'), 'reste à mandater');
    $this->m->mandat($e, '1000000');
    expect($this->eng->situation($e->fresh())['reste_a_mandater'])->toBe('0.00');
    refuse(fn () => $this->eng->modifier($e, $this->m->saisieEngagement($e->fresh(), ['montant' => '9999999']), $this->m->u['compta']), 'déjà mandaté');
});

it('refuse d\'annuler une saisie dont dépend une saisie active en aval', function () {
    $u = $this->m->u['compta'];
    $e = $this->m->engagement($this->ptba, '10000000');
    $m = $this->m->mandat($e, '4000000');
    refuse(fn () => $this->eng->annuler($e, $u, 'Erreur de saisie'), 'un mandat s\'appuie');
    $p = $this->m->paiement($m, '1000000');
    refuse(fn () => $this->mdt->annuler($m, $u, 'Erreur de saisie'), 'un paiement s\'appuie');
    $this->pai->annuler($p, $u, 'Virement non émis');
    $this->mdt->annuler($m, $u, 'Erreur de saisie');
    $this->eng->annuler($e, $u, 'Erreur de saisie');
    expect(dispo($this->m, $this->ptba))->toBe('25000000.00');
});

/* ---------- Décaissements ---------- */

it('compte le paiement dès la saisie et ne dépasse jamais le mandat, même par correction', function () {
    $m = $this->m->mandat($this->m->engagement($this->ptba, '10000000'), '10000000');
    $p = $this->m->paiement($m, '4000000', 'VIR-1'); // aucun fonds mobilisé ni pièce exigés
    expect($p->statut)->toBe(StatutOperation::Confirme);
    $this->m->paiement($m, '3000000');
    refuse(fn () => $this->m->paiement($m, '3000001'), 'reste à payer');
    refuse(fn () => $this->pai->modifier($p, $this->m->saisiePaiement('7000001', 'VIR-1'), $this->m->u['compta']), 'reste à payer');
    $this->pai->modifier($p, $this->m->saisiePaiement('7000000', 'VIR-1'), $this->m->u['compta']);
    expect($this->mdt->situation($m->fresh()))->toMatchArray(['paye' => '10000000.00', 'reste_a_payer' => '0.00']);
    refuse(fn () => $this->mdt->modifier($m, ['montant' => '9999999', 'date_mandat' => $this->m->jour('03-01'), 'service_fait_le' => $this->m->jour('03-01'),
        'service_fait_description' => 'Reçu'], $this->m->u['compta']), 'déjà payé');
});

it('enregistre et corrige les mobilisations sans bloquer les paiements', function () {
    $u = $this->m->u['compta'];
    $mobilisation = $this->m->mobiliser('ETAT', '2000000', $this->ptba);
    app(MobilisationService::class)->modifier($mobilisation, ['source_id' => $this->m->sources['ETAT']->id, 'ptba_id' => $this->ptba->id,
        'montant' => '2500000', 'date_mobilisation' => $this->m->jour('01-16')], $u);
    expect($mobilisation->fresh()->montant)->toBe('2500000.00');
    $m = $this->m->mandat($this->m->engagement($this->ptba, '10000000'), '10000000');
    $this->m->paiement($m, '10000000');
    app(MobilisationService::class)->annuler($mobilisation, $u, 'Avis erroné');
    expect($mobilisation->fresh()->statut)->toBe(StatutOperation::Annule);
});

it('rend le double paiement impossible', function () {
    $m = $this->m->mandat($this->m->engagement($this->ptba, '10000000'), '10000000');
    $p = $this->m->paiement($m, '4000000', 'VIR-77', ['jeton' => 'j-pai']);
    expect($this->m->paiement($m, '4000000', 'VIR-78', ['jeton' => 'j-pai'])->id)->toBe($p->id);
    refuse(fn () => $this->m->paiement($m, '4000000', 'VIR-77'), 'déjà utilisée');
    // La contrainte de base tient même en contournant le service.
    expect(fn () => DB::table('decaissements')->insert(collect((array) DB::table('decaissements')->find($p->id))
        ->except(['id', 'transaction_active'])->merge(['reference' => 'AUTRE', 'jeton' => null])->all()))
        ->toThrow(UniqueConstraintViolationException::class);
    // Une saisie annulée libère sa référence de transaction.
    $this->pai->annuler($p, $this->m->u['compta'], 'Erreur de paiement');
    expect($this->m->paiement($m, '4000000', 'VIR-77')->statut)->toBe(StatutOperation::Confirme);
});

/* ---------- Règles transversales ---------- */

it('n\'autorise aucune suppression physique d\'une saisie, même en SQL direct', function () {
    $e = $this->m->engagement($this->ptba, '1000');
    expect(fn () => DB::table('engagements')->where('id', $e->id)->delete())->toThrow(QueryException::class);
});

it('réserve la saisie au comptable et à l\'administrateur ; le directeur consulte', function () {
    $e = $this->m->engagement($this->ptba, '1000000');
    $donnees = $this->m->saisieEngagement($e);
    refuse(fn () => $this->eng->creer($donnees, $this->m->u['directeur']), 'pas le droit');
    refuse(fn () => $this->eng->modifier($e, $donnees, $this->m->u['directeur']), 'pas le droit');
    refuse(fn () => $this->eng->annuler($e, $this->m->u['directeur'], 'Tentative'), 'pas le droit');
    $this->eng->modifier($e, $donnees, $this->m->u['admin']);
    $this->eng->annuler($e, $this->m->u['admin'], 'Annulation par l\'administrateur');
    expect($e->fresh()->statut)->toBe(StatutOperation::Annule);
});

it('garde le journal d\'audit en ajout seul, y compris en SQL direct', function () {
    $e = $this->m->engagement($this->ptba, '1000');
    $this->eng->annuler($e, $this->m->u['compta'], 'Erreur de saisie');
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
    $e = $this->m->engagement($this->ptba, '1000000');
    $ptbas = app(PtbaService::class);
    $ptbas->changerStatut($this->ptba->fresh(), StatutPtba::Cloture, $u);
    refuse(fn () => $this->m->engagement($this->ptba, '1000'), 'aucune saisie');
    refuse(fn () => $this->m->mandat($e, '1000'), 'aucune saisie');
    refuse(fn () => $this->eng->annuler($e, $u, 'Erreur de saisie'), 'aucune saisie');
    refuse(fn () => $ptbas->changerStatut($this->ptba->fresh(), StatutPtba::EnCours, $u), 'motivée');
    $ptbas->changerStatut($this->ptba->fresh(), StatutPtba::EnCours, $u, 'Régularisation de fin d\'année');
    expect($this->m->mandat($e, '1000')->statut)->toBe(StatutOperation::Valide);
});
