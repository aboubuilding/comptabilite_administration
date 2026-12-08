<?php

namespace Database\Seeders;

use App\Enums\StatutPtba;
use App\Enums\TypeElement;
use App\Imports\ImportPtbaService;
use App\Models\AffectationRole;
use App\Models\Bailleur;
use App\Models\CategorieDepense;
use App\Models\Circuit;
use App\Models\CompteTresorerie;
use App\Models\Direction;
use App\Models\Exercice;
use App\Models\Fournisseur;
use App\Models\Indicateur;
use App\Models\LigneBudgetaire;
use App\Models\Organisation;
use App\Models\Ptba;
use App\Models\Role;
use App\Models\RubriquePip;
use App\Models\Service;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Services\Circuits\CircuitService;
use App\Services\Execution\DecaissementService;
use App\Services\Execution\DegagementService;
use App\Services\Execution\EngagementService;
use App\Services\Execution\MandatementService;
use App\Services\Execution\MobilisationService;
use App\Services\LigneHorsService;
use App\Services\MarcheService;
use App\Services\OrganisationService;
use App\Services\PieceJointeService;
use App\Services\ProjetService;
use App\Services\Ptba\PtbaService;
use App\Services\Ptba\StructurePtbaService;
use App\Services\Ptba\SuiviPhysiqueService;
use App\Services\TdrService;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/**
 * Données de DÉMONSTRATION (toutes libellées « DÉMO »). Interdit en production.
 * Tout passe par les services : les règles de gestion sont respectées.
 */
class DemoSeeder extends Seeder
{
    public const MOT_DE_PASSE = 'Demo@PTBA2026';

    /** @var array<string, User> */
    private array $u = [];

    private array $src = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Les données de démonstration sont interdites en production.');
        }
        if (User::where('email', 'superadmin@demo.test')->exists()) {
            $this->command?->warn('Données de démonstration déjà présentes : rien à faire.');

            return;
        }

        $super = new User(['name' => 'Super Administrateur DÉMO', 'email' => 'superadmin@demo.test', 'password' => self::MOT_DE_PASSE, 'actif' => true]);
        $super->est_super_admin = true;
        $super->save();

        $service = app(OrganisationService::class);
        $a = $service->inscrire(['nom' => 'Ministère DÉMO de la Planification', 'sigle' => 'MPD-DEMO', 'adresse' => 'Quartier administratif (DÉMO)',
            'admin_nom' => 'Afi Administrateur DÉMO', 'admin_email' => 'admin@demo.test', 'password' => self::MOT_DE_PASSE]);
        $b = $service->inscrire(['nom' => 'Agence DÉMO de l\'Eau', 'sigle' => 'ADE-DEMO', 'admin_nom' => 'Kossi Administrateur DÉMO',
            'admin_email' => 'admin.eau@demo.test', 'password' => self::MOT_DE_PASSE]);
        $service->approuver($a, $super);
        $service->approuver($b, $super);
        $service->inscrire(['nom' => 'Office DÉMO des Archives (en attente)', 'sigle' => 'OAN-DEMO', 'type_demande' => 'demonstration',
            'message' => 'Nous souhaitons une démonstration.', 'admin_nom' => 'Demandeur DÉMO', 'admin_email' => 'demande@demo.test', 'password' => self::MOT_DE_PASSE]);

        Tenant::pour($a->id, fn () => $this->ministere($a->fresh()));
        Tenant::pour($b->id, fn () => $this->agence($b->fresh()));
        Auth::forgetUser();
    }

    private function par(string $cle): User
    {
        $user = $this->u[$cle];
        Auth::setUser($user);

        return $user;
    }

    private function utilisateur(Organisation $org, string $cle, string $nom, string $email, string $profil, ?Direction $direction = null, ?Service $svc = null): User
    {
        $user = new User(['name' => $nom, 'email' => $email, 'password' => self::MOT_DE_PASSE, 'actif' => true,
            'direction_id' => $direction?->id, 'service_id' => $svc?->id, 'fonction' => config('droits.profils')[$profil][0]]);
        $user->organisation_id = $org->id;
        $user->save();
        AffectationRole::create(['user_id' => $user->id, 'role_id' => Role::where('code', $profil)->value('id')]);

        return $this->u[$cle] = $user;
    }

    private function piece(object $objet, string $categorie, User $user): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        app(PieceJointeService::class)->ajouter($objet, new UploadedFile($chemin, "justificatif-{$categorie}-DEMO.pdf", 'application/pdf', null, true), $categorie, $user);
    }

    private function ministere(Organisation $org): void
    {
        $this->u['admin'] = $org->adminPrincipal;
        Auth::setUser($this->u['admin']);

        $dir = [];
        foreach (['DPSE' => 'Direction de la Planification et du Suivi-Évaluation (DÉMO)', 'DAF' => 'Direction Administrative et Financière (DÉMO)', 'DSI' => 'Direction des Systèmes d\'Information (DÉMO)'] as $code => $lib) {
            $dir[$code] = Direction::create(['code' => $code, 'libelle' => $lib]);
        }
        $svcPlan = Service::create(['code' => 'SPL', 'libelle' => 'Service Planification (DÉMO)', 'direction_id' => $dir['DPSE']->id]);
        Service::create(['code' => 'SCO', 'libelle' => 'Service Comptabilité (DÉMO)', 'direction_id' => $dir['DAF']->id]);
        Service::create(['code' => 'SRE', 'libelle' => 'Service Réseaux (DÉMO)', 'direction_id' => $dir['DSI']->id]);

        $this->utilisateur($org, 'directeur', 'Didier Directeur DÉMO', 'directeur@demo.test', 'directeur', $dir['DPSE']);
        $this->utilisateur($org, 'comptable', 'Pascal Comptable DÉMO', 'comptable@demo.test', 'comptable', $dir['DAF'], $svcPlan);

        // Exercices
        $ex = [];
        foreach ([2025 => 'ouvert', 2026 => 'ouvert', 2027 => 'preparation'] as $annee => $statut) {
            $ex[$annee] = Exercice::create(['annee' => $annee, 'date_debut' => "$annee-01-01", 'date_fin' => "$annee-12-31", 'statut' => $statut]);
        }

        // Bailleurs et sources
        $this->src['ETAT'] = SourceFinancement::where('code', 'ETAT')->first();
        foreach ([['BM', 'Banque mondiale (DÉMO)', 'bailleur'], ['UE', 'Union européenne (DÉMO)', 'bailleur'], ['PNUD', 'PNUD (DÉMO)', 'ptf']] as [$sigle, $nom, $type]) {
            $b = Bailleur::create(['sigle' => $sigle, 'nom' => $nom, 'type_partenaire' => $type, 'email' => strtolower($sigle).'@demo.test', 'contact' => 'Point focal DÉMO']);
            $this->src[$sigle] = SourceFinancement::create(['code' => $sigle, 'libelle' => $nom, 'type' => $type, 'bailleur_id' => $b->id]);
        }

        $pip = RubriquePip::create(['code' => 'PIP-GOUV', 'libelle' => 'Gouvernance et capacités (DÉMO)']);
        RubriquePip::create(['code' => 'PIP-NUM', 'libelle' => 'Transformation numérique (DÉMO)']);
        $categories = [];
        foreach (['FONCT' => 'Charges de fonctionnement', 'FOURN' => 'Fournitures', 'ENTR' => 'Entretien des bâtiments', 'MAINT' => 'Maintenance informatique', 'DEPL' => 'Déplacements', 'DIV' => 'Charges diverses', 'EXC' => 'Dépenses exceptionnelles'] as $code => $lib) {
            $categories[$code] = CategorieDepense::create(['code' => $code, 'libelle' => "$lib (DÉMO)"]);
        }

        $fournisseurs = [];
        foreach ([['F001', 'Cabinet Conseil Horizon DÉMO', 'entreprise'], ['F002', 'Bureautique Services DÉMO', 'entreprise'], ['F003', 'InfoTech Solutions DÉMO', 'entreprise'], ['F004', 'ONG Savoirs DÉMO', 'association'], ['F005', 'Garage Central DÉMO', 'entreprise']] as $i => [$code, $raison, $type]) {
            $fournisseurs[$code] = Fournisseur::create(['code' => $code, 'raison_sociale' => $raison, 'type' => $type, 'identifiant_fiscal' => 'IFU-DEMO-'.($i + 1),
                'telephone' => '00 00 00 0'.$i, 'email' => strtolower($code).'@fournisseur-demo.test', 'contact' => 'Contact DÉMO', 'banque' => 'Banque DÉMO', 'compte_bancaire' => 'DEMO-0000-000'.$i]);
        }

        $comptes = [
            'banque' => CompteTresorerie::create(['code' => 'BQ1', 'libelle' => 'Compte principal DÉMO', 'type' => 'banque', 'numero_compte' => 'DEMO-TRESOR-001']),
            'caisse' => CompteTresorerie::create(['code' => 'CAI', 'libelle' => 'Caisse de menues dépenses DÉMO', 'type' => 'caisse']),
        ];

        // ---------- PTBA de référence : 100 000 000 FCFA, budget initial figé ----------
        $ptbas = app(PtbaService::class);
        $structure = app(StructurePtbaService::class);
        $projet = app(ProjetService::class)->enregistrer(['code' => 'PIP-RCI', 'intitule' => 'Renforcement des capacités institutionnelles (DÉMO)',
            'rubrique_pip_id' => $pip->id, 'direction_id' => $dir['DPSE']->id, 'date_debut' => '2025-01-01', 'date_fin' => '2027-12-31', 'cout_total' => '250000000'], $this->par('comptable'));
        [$principal, $c2] = $this->ptbaReference($ex[2026], $dir['DPSE'], 'PTBA-DPSE-2026', $pip->id, $projet->id);
        $ptbas->figerBudgetInitial($principal, $this->par('comptable'));

        // Mobilisations
        $mobilisations = app(MobilisationService::class);
        foreach (['ETAT' => ['30000000', '2026-02-10'], 'BM' => ['25000000', '2026-02-10'], 'UE' => ['10000000', '2026-02-10'], 'PNUD' => ['5000000', '2026-10-05']] as $code => [$montant, $date]) {
            $mobilisations->creer(['source_id' => $this->src[$code]->id, 'ptba_id' => $principal->id, 'montant' => $montant, 'date_mobilisation' => $date, 'justificatif' => "Avis de crédit DÉMO $code"], $this->par('comptable'));
        }

        // Ligne budgétaire d'une activité : tenue par le système, elle porte le code de l'activité.
        $ligne = fn (string $code) => LigneBudgetaire::where('ptba_id', $principal->id)->where('code', $code)->firstOrFail();

        // ---------- Marché lié à une activité ----------
        $marches = app(MarcheService::class);
        $marche = $marches->enregistrer(['objet' => 'Formation des cadres en gestion axée sur les résultats (DÉMO)', 'type' => 'marche', 'mode_passation' => 'Demande de cotation',
            'exercice_id' => $ex[2026]->id, 'fournisseur_id' => $fournisseurs['F001']->id, 'ligne_budgetaire_id' => $ligne('A1.1')->id, 'montant' => '18000000',
            'date_signature' => '2026-02-20', 'date_debut' => '2026-03-01', 'date_fin' => '2026-10-31'], $this->par('comptable'));
        foreach ([[1, '2026-01-12'], [2, '2026-02-02'], [3, '2026-02-18'], [4, '2026-03-02']] as [$n, $date]) {
            $marches->etape($marche, ['date_etape' => $date, 'reference' => "PV-DEMO-$n"], $this->par('comptable'));
        }
        $marche->refresh();
        $marches->avenant($marche, ['numero' => 'AV-01', 'montant' => '1500000', 'date_avenant' => '2026-06-15', 'motif' => 'Session supplémentaire (DÉMO)'], $this->par('comptable'));
        $l1 = $marches->ajouterLivrable($marche, ['intitule' => 'Rapport de la première session (DÉMO)', 'date_prevue' => '2026-04-30'], $this->par('comptable'));
        $marches->remettreLivrable($l1, '2026-04-28', $this->par('comptable'));
        $marches->ajouterLivrable($marche, ['intitule' => 'Rapport final (DÉMO)', 'date_prevue' => '2026-10-15'], $this->par('comptable'));
        $facture = $marches->ajouterFacture($marche, ['numero' => 'FAC-DEMO-001', 'date_facture' => '2026-05-05', 'montant' => '9000000'], $this->par('comptable'));

        // ---------- TDR des activités ----------
        $tdrs = app(TdrService::class);
        $tdr = function (string $activite, string $titre, string $montant, string $debut, string $fin) use ($tdrs, $ligne, $principal) {
            $t = $tdrs->creer($principal, $ligne($activite)->ptba_element_id, [
                'titre' => "$titre (DÉMO)", 'montant' => $montant, 'date_debut' => $debut, 'date_fin' => $fin, 'responsable_id' => $this->u['comptable']->id,
                'contexte' => "Contexte de démonstration : $titre.", 'objectifs' => "Réaliser la mission « $titre » dans les délais prévus.",
                'resultats_attendus' => 'Livrables remis (DÉMO).', 'methodologie' => 'Préparation, mise en œuvre, restitution (DÉMO).',
            ], $this->par('comptable'));
            $this->piece($t, 'tdr', $this->u['comptable']);

            return $t;
        };
        $tdrCentre = $tdr('A1.2', 'Équipement du centre de formation', '16000000', '2026-04-01', '2026-09-30');
        $tdrEtude = $tdr('A2.1', 'Étude diagnostique institutionnelle', '12000000', '2026-05-15', '2026-10-31');
        $tdrAteliers = $tdr('A2.2', 'Ateliers de restitution régionaux', '8000000', '2026-07-01', '2026-12-20');
        $tdr('A1.1', 'Évaluation des acquis des formations', '2000000', '2026-11-01', '2026-12-15');
        $abandonne = $tdr('A2.2', 'Atelier national (version abandonnée)', '3000000', '2026-06-01', '2026-06-30');
        $tdrs->annuler($abandonne, 'Remplacé par les ateliers régionaux (DÉMO)', $this->par('comptable'));

        // ---------- Chaîne de la dépense ----------
        $eng = app(EngagementService::class);
        $mdt = app(MandatementService::class);
        $pai = app(DecaissementService::class);

        $engager = function (string $activite, string $source, string $montant, string $date, string $objet, string $fournisseur, array $extra = []) use ($eng, $ligne, $fournisseurs) {
            $e = $eng->creer($extra + ['ligne_budgetaire_id' => $ligne($activite)->id, 'source_id' => $this->src[$source]->id, 'montant' => $montant, 'date_engagement' => $date,
                'objet' => "$objet (DÉMO)", 'fournisseur_id' => $fournisseurs[$fournisseur]->id], $this->par('comptable'));
            $this->piece($e, 'justificatif', $this->u['comptable']);

            return $e;
        };
        $e1 = $engager('A1.1', 'ETAT', '9000000', '2026-03-05', 'Première tranche de formation', 'F001', ['marche_id' => $marche->id]);
        $e2 = $engager('A1.1', 'BM', '8000000', '2026-04-10', 'Deuxième tranche de formation', 'F001', ['marche_id' => $marche->id]);
        $e3 = $engager('A1.2', 'BM', '12000000', '2026-04-22', 'Équipements pédagogiques', 'F002', ['tdr_id' => $tdrCentre->id]);
        $e4 = $engager('A2.1', 'UE', '7000000', '2026-06-08', 'Étude diagnostique', 'F004', ['tdr_id' => $tdrEtude->id]);
        $engager('A2.2', 'ETAT', '4500000', '2026-07-14', 'Ateliers de restitution', 'F004', ['tdr_id' => $tdrAteliers->id]);
        $engager('A1.2', 'ETAT', '3000000', '2026-11-12', 'Mobilier de salle', 'F002', ['tdr_id' => $tdrCentre->id]);
        $engager('A2.1', 'PNUD', '2500000', '2026-11-18', 'Appui technique', 'F003', ['tdr_id' => $tdrEtude->id]);
        $errone = $engager('A2.2', 'BM', '1000000', '2026-11-20', 'Reprographie saisie en double', 'F002');
        $eng->annuler($errone, $this->par('comptable'), 'Saisie en double (DÉMO)');

        $mandater = function ($e, string $montant, string $date, array $extra = []) use ($mdt) {
            $m = $mdt->creer($e, $extra + ['montant' => $montant, 'date_mandat' => $date, 'service_fait_le' => $date, 'service_fait_description' => 'Prestation réceptionnée conforme (DÉMO)'], $this->par('comptable'));
            $this->piece($m, 'service_fait', $this->u['comptable']);

            return $m;
        };
        $m1 = $mandater($e1, '9000000', '2026-05-10', ['facture_id' => $facture->id]);
        $m2 = $mandater($e3, '10000000', '2026-06-20');
        $m3 = $mandater($e4, '4000000', '2026-08-03');
        $mandater($e2, '3000000', '2026-09-15');

        $payer = function ($m, string $montant, string $date, string $ref) use ($pai, $comptes) {
            $p = $pai->creer($m, ['montant' => $montant, 'date_paiement' => $date, 'mode_paiement' => 'virement', 'compte_tresorerie_id' => $comptes['banque']->id, 'reference_transaction' => $ref], $this->par('comptable'));
            $this->piece($p, 'paiement', $this->u['comptable']);

            return $p;
        };
        $payer($m1, '5000000', '2026-05-25', 'VIR-DEMO-0001');
        $payer($m1, '4000000', '2026-06-30', 'VIR-DEMO-0002');
        $payer($m2, '6000000', '2026-07-15', 'VIR-DEMO-0003');
        $payer($m2, '2000000', '2026-09-02', 'VIR-DEMO-0004');
        $payer($m3, '4000000', '2026-09-20', 'VIR-DEMO-0005');

        app(DegagementService::class)->creer($e4, ['montant' => '500000', 'motif' => 'Reliquat d\'étude non consommé (DÉMO)'], $this->par('comptable'));

        // Suivi physique : réalisations sur les résultats attendus.
        $suivi = app(SuiviPhysiqueService::class);
        foreach (Indicateur::where('ptba_id', $principal->id)->orderBy('id')->get() as $i => $indicateur) {
            foreach ([[['25', '2026-04-15'], ['20', '2026-08-20']], [['2', '2026-06-30']], [['1', '2026-09-10']]][$i] ?? [] as [$q, $date]) {
                $r = $suivi->realiser($indicateur, ['quantite' => $q, 'date_effective' => $date, 'commentaire' => 'Réalisation constatée (DÉMO)'], $this->par('comptable'));
                $this->piece($r, 'justificatif', $this->u['comptable']);
            }
        }

        // ---------- Budget actualisé après le gel : une activité non planifiée ----------
        $courante = $principal->versionCourante();
        $noeudC2 = $courante->elements()->where('ptba_element_id', $c2)->first();
        $structure->definirBudgetComposante($noeudC2, '37000000', $this->par('comptable'));
        $a23 = $structure->ajouterElement($courante, TypeElement::Activite, $c2, ['code' => 'A2.3', 'libelle' => 'Mener une mission de suivi (DÉMO)',
            'date_debut' => '2026-10-01', 'date_fin' => '2026-12-15', 'responsable_id' => $this->u['comptable']->id], $this->u['comptable']);
        $structure->definirBudget($courante, '102000000', [$this->src['ETAT']->id => '42000000', $this->src['BM']->id => '35000000', $this->src['UE']->id => '15000000', $this->src['PNUD']->id => '10000000'], $this->u['comptable']);
        $structure->definirBudgetActivite($a23, '2000000', [$this->src['ETAT']->id => '2000000'], $this->u['comptable']);

        // ---------- Autres PTBA ----------
        $this->ptbaAvecSousComposante($ex[2026], $dir['DSI']);

        $incoherent = $this->ptbaSimple('PTBA-DAF-2026', 'Amélioration de la gestion financière (DÉMO, à vérifier)', $ex[2026], $dir['DAF'], '20000000');
        $structure->definirBudget($incoherent->versionCourante(), '25000000', [$this->src['ETAT']->id => '20000000'], $this->par('comptable'));

        $ancien = $this->ptbaSimple('PTBA-DPSE-2025', 'Planification stratégique 2025 (DÉMO)', $ex[2025], $dir['DPSE'], '30000000', $projet->id);
        $mobilisations->creer(['source_id' => $this->src['ETAT']->id, 'ptba_id' => $ancien->id, 'montant' => '30000000', 'date_mobilisation' => '2025-02-01', 'justificatif' => 'Arrêté DÉMO 2025'], $this->par('comptable'));
        $ancienneLigne = LigneBudgetaire::where('ptba_id', $ancien->id)->first();
        $ancienEng = $eng->creer(['ligne_budgetaire_id' => $ancienneLigne->id, 'source_id' => $this->src['ETAT']->id, 'montant' => '24000000', 'date_engagement' => '2025-03-10', 'objet' => 'Appui à la planification 2025 (DÉMO)', 'fournisseur_id' => $fournisseurs['F004']->id], $this->par('comptable'));
        $payer($mandater($ancienEng, '18000000', '2025-07-01'), '18000000', '2025-07-30', 'VIR-DEMO-2025-01');
        $ptbas->changerStatut($ancien->refresh(), StatutPtba::Cloture, $this->par('comptable'), 'Fin d\'exercice (DÉMO)');
        $ex[2025]->update(['statut' => 'cloture']);

        // Import Excel contrôlé avec erreurs (le modèle ne reprend pas les activités engagées du PTBA) : rien n'est écrit.
        $imports = app(ImportPtbaService::class);
        $imports->televerser($principal, new UploadedFile($imports->modele('detaille'), 'import-DEMO.xlsx', null, null, true), $this->par('comptable'));

        // ---------- Circuits (lot 5) : une version 2 du circuit par défaut, en brouillon, avec un visa validé ----------
        $circuits = app(CircuitService::class);
        $brouillon = $circuits->nouvelleVersion(Circuit::where('code', 'DEFAUT')->firstOrFail(), $this->par('admin'));
        $circuits->ajouterPhase($brouillon, ['libelle' => 'Visa du contrôleur financier (DÉMO)', 'type' => 'autre', 'validation_requise' => true, 'pieces_requises' => ['justificatif']], $this->par('admin'));

        // ---------- Hors PTBA ----------
        $lignesHors = app(LigneHorsService::class);
        $hors = [];
        foreach ([['HP-FONCT', 'Fonctionnement courant', 'FONCT', 'DAF', '15000000'], ['HP-MAINT', 'Maintenance du parc informatique', 'MAINT', 'DSI', '8000000'], ['HP-ENTR', 'Entretien des bâtiments', 'ENTR', 'DAF', '12000000'], ['HP-DEPL', 'Missions et déplacements', 'DEPL', 'DPSE', '6000000']] as [$code, $lib, $cat, $d, $montant]) {
            $hors[$code] = $lignesHors->enregistrer(['exercice_id' => $ex[2026]->id, 'code' => $code, 'libelle' => "$lib (DÉMO)", 'categorie_depense_id' => $categories[$cat]->id, 'direction_id' => $dir[$d]->id, 'credits' => [$this->src['ETAT']->id => $montant]], $this->par('comptable'));
        }
        $mobilisations->creer(['source_id' => $this->src['ETAT']->id, 'exercice_id' => $ex[2026]->id, 'montant' => '20000000', 'date_mobilisation' => '2026-01-20', 'justificatif' => 'Délégation de crédits DÉMO'], $this->par('comptable'));

        foreach ([['HP-FONCT', '3200000', '2026-03-18', 'Fournitures de bureau', 'F002', false, true], ['HP-MAINT', '2750000', '2026-05-12', 'Contrat de maintenance des serveurs', 'F003', true, true], ['HP-ENTR', '4100000', '2026-10-02', 'Réfection de la toiture', 'F005', false, false]] as $i => [$code, $montant, $date, $objet, $f, $inscritPip, $payerAussi]) {
            $e = $eng->creer(['ligne_budgetaire_id' => $hors[$code]->id, 'source_id' => $this->src['ETAT']->id, 'montant' => $montant, 'date_engagement' => $date, 'objet' => "$objet (DÉMO)", 'fournisseur_id' => $fournisseurs[$f]->id, 'inscrit_pip' => $inscritPip, 'rubrique_pip_id' => $pip->id], $this->par('comptable'));
            if ($payerAussi) {
                $payer($mandater($e, $montant, $date), $montant, $date, 'VIR-DEMO-HP-'.$i);
            }
        }
    }

    /** @return array{0: Ptba, 1: int} le PTBA et l'identifiant de sa composante C2 */
    private function ptbaReference(Exercice $ex, Direction $dir, string $code, int $pipId, ?int $projetId = null): array
    {
        $ptbas = app(PtbaService::class);
        $s = app(StructurePtbaService::class);
        $u = $this->par('comptable');
        $ptba = $ptbas->creer(['exercice_id' => $ex->id, 'direction_id' => $dir->id, 'responsable_id' => $u->id, 'code' => $code, 'intitule' => 'Renforcement des capacités institutionnelles (DÉMO)', 'projet_id' => $projetId], $u);
        $v = $ptba->versionCourante();
        $c1 = $s->ajouterElement($v, TypeElement::Composante, null, ['code' => 'C1', 'libelle' => 'Développement des compétences (DÉMO)', 'budget' => '65000000'], $u);
        $c2 = $s->ajouterElement($v, TypeElement::Composante, null, ['code' => 'C2', 'libelle' => 'Études et pilotage (DÉMO)', 'budget' => '35000000'], $u);
        $activite = fn ($parent, $code, $lib, $debut, $fin, $inscrit = false) => $s->ajouterElement($v, TypeElement::Activite, $parent->ptba_element_id, [
            'code' => $code, 'libelle' => "$lib (DÉMO)", 'description' => 'Activité de démonstration.', 'date_debut' => $debut, 'date_fin' => $fin,
            'responsable_id' => $u->id, 'inscrit_pip' => $inscrit, 'rubrique_pip_id' => $inscrit ? $pipId : null], $u);
        $a11 = $activite($c1, 'A1.1', 'Former les cadres à la gestion axée sur les résultats', '2026-02-01', '2026-12-15', true);
        $a12 = $activite($c1, 'A1.2', 'Équiper le centre de formation', '2026-03-01', '2026-09-30');
        $a21 = $activite($c2, 'A2.1', 'Réaliser l\'étude diagnostique institutionnelle', '2026-04-01', '2026-10-31', true);
        $a22 = $activite($c2, 'A2.2', 'Organiser les ateliers de restitution', '2026-06-01', '2026-12-20');

        $src = fn (string $c) => $this->src[$c]->id;
        // Budget de chaque activité par source, puis contributions annoncées au PTBA.
        foreach ([
            [$a11, '35000000', ['ETAT' => '15000000', 'BM' => '15000000', 'PNUD' => '5000000']],
            [$a12, '30000000', ['ETAT' => '10000000', 'BM' => '15000000', 'UE' => '5000000']],
            [$a21, '22000000', ['ETAT' => '7000000', 'UE' => '10000000', 'PNUD' => '5000000']],
            [$a22, '13000000', ['ETAT' => '8000000', 'BM' => '5000000']],
        ] as [$element, $cout, $credits]) {
            $s->definirBudgetActivite($element, $cout, collect($credits)->mapWithKeys(fn ($m, $c) => [$src($c) => $m])->all(), $u);
        }
        $s->definirBudget($v, '100000000', [$src('ETAT') => '40000000', $src('BM') => '35000000', $src('UE') => '15000000', $src('PNUD') => '10000000'], $u);
        // La composante C1 est répartie par source (cumul de ses activités) ; C2 reste en cumul simple.
        $s->recalculerFinancementComposante($c1, $u);
        // Programmation financière indicative des activités de C1.
        $s->programmerActivite($a11, [3 => '8000000', 5 => '9000000', 7 => '9000000', 10 => '9000000'], $u);
        $s->programmerActivite($a12, [4 => '10000000', 6 => '12000000', 9 => '8000000'], $u);
        // Résultats attendus de chaque activité.
        $s->enregistrerIndicateur($v, $a11->ptba_element_id, ['libelle' => 'Cadres formés (DÉMO)', 'unite' => 'personnes', 'cible' => '60'], [3 => '15', 6 => '15', 9 => '15', 11 => '15'], $u);
        $s->enregistrerIndicateur($v, $a12->ptba_element_id, ['libelle' => 'Salles équipées (DÉMO)', 'unite' => 'salles', 'cible' => '4'], [5 => '2', 8 => '2'], $u);
        $s->enregistrerIndicateur($v, $a21->ptba_element_id, ['libelle' => 'Rapports d\'étude produits (DÉMO)', 'unite' => 'rapports', 'cible' => '2'], [6 => '1', 10 => '1'], $u);
        $s->enregistrerIndicateur($v, $a22->ptba_element_id, ['libelle' => 'Ateliers tenus (DÉMO)', 'unite' => 'ateliers', 'cible' => '5'], [7 => '2', 10 => '2', 12 => '1'], $u);

        return [$ptba->refresh(), $c2->ptba_element_id];
    }

    private function ptbaSimple(string $code, string $intitule, Exercice $ex, Direction $dir, string $budget, ?int $projetId = null)
    {
        $s = app(StructurePtbaService::class);
        $u = $this->par('comptable');
        $ptba = app(PtbaService::class)->creer(['exercice_id' => $ex->id, 'direction_id' => $dir->id, 'responsable_id' => $u->id, 'code' => $code, 'intitule' => $intitule, 'projet_id' => $projetId], $u);
        $v = $ptba->versionCourante();
        $c = $s->ajouterElement($v, TypeElement::Composante, null, ['code' => 'C1', 'libelle' => 'Composante principale (DÉMO)', 'budget' => $budget], $u);
        $a = $s->ajouterElement($v, TypeElement::Activite, $c->ptba_element_id, ['code' => 'A1', 'libelle' => 'Activité principale (DÉMO)', 'responsable_id' => $u->id, 'date_debut' => $ex->annee.'-02-01', 'date_fin' => $ex->annee.'-11-30'], $u);
        $s->definirBudgetActivite($a, $budget, [$this->src['ETAT']->id => $budget], $u);
        $s->definirBudget($v, $budget, [$this->src['ETAT']->id => $budget], $u);
        $s->enregistrerIndicateur($v, $a->ptba_element_id, ['libelle' => 'Livrables produits (DÉMO)', 'unite' => 'livrables', 'cible' => '4'], [3 => '1', 6 => '1', 9 => '1', 11 => '1'], $u);

        return $ptba->refresh();
    }

    private function ptbaAvecSousComposante(Exercice $ex, Direction $dir): void
    {
        $s = app(StructurePtbaService::class);
        $u = $this->par('comptable');
        $ptba = app(PtbaService::class)->creer(['exercice_id' => $ex->id, 'direction_id' => $dir->id, 'responsable_id' => $u->id, 'code' => 'PTBA-DSI-2026', 'intitule' => 'Modernisation du système d\'information (DÉMO)'], $u);
        $v = $ptba->versionCourante();
        $c1 = $s->ajouterElement($v, TypeElement::Composante, null, ['code' => 'C1', 'libelle' => 'Infrastructures numériques (DÉMO)', 'budget' => '45000000'], $u);
        $sous = $s->ajouterElement($v, TypeElement::Composante, $c1->ptba_element_id, ['code' => 'C1.1', 'libelle' => 'Réseaux et sécurité (DÉMO)', 'budget' => '30000000'], $u);
        foreach ([['A1.1.1', 'Déployer le réseau', $sous, '28000000'], ['A1.2', 'Acquérir les serveurs', $c1, '14000000']] as [$code, $lib, $parent, $cout]) {
            $a = $s->ajouterElement($v, TypeElement::Activite, $parent->ptba_element_id, ['code' => $code, 'libelle' => "$lib (DÉMO)", 'responsable_id' => $u->id, 'date_debut' => '2026-03-01', 'date_fin' => '2026-12-10'], $u);
            $s->definirBudgetActivite($a, $cout, [$this->src['ETAT']->id => $cout], $u);
        }
        $s->definirBudget($v, '42000000', [$this->src['ETAT']->id => '42000000'], $u);
    }

    private function agence(Organisation $org): void
    {
        $this->u = ['admin' => $org->adminPrincipal];
        Auth::setUser($this->u['admin']);
        $dir = Direction::create(['code' => 'DT', 'libelle' => 'Direction Technique (DÉMO Eau)']);
        $this->utilisateur($org, 'directeur', 'Ama Directrice Eau DÉMO', 'directeur.eau@demo.test', 'directeur', $dir);
        $this->utilisateur($org, 'comptable', 'Edem Comptable Eau DÉMO', 'comptable.eau@demo.test', 'comptable', $dir);
        $ex = Exercice::create(['annee' => 2026, 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31', 'statut' => 'ouvert']);
        $this->src = ['ETAT' => SourceFinancement::where('code', 'ETAT')->first()];
        $f = Fournisseur::create(['code' => 'F001', 'raison_sociale' => 'Forages du Nord DÉMO', 'type' => 'entreprise', 'identifiant_fiscal' => 'IFU-DEMO-1']);
        $ptba = $this->ptbaSimple('PTBA-DT-2026', 'Hydraulique villageoise (DÉMO Eau)', $ex, $dir, '75000000');
        app(EngagementService::class)->creer(['ligne_budgetaire_id' => LigneBudgetaire::where('ptba_id', $ptba->id)->value('id'), 'source_id' => $this->src['ETAT']->id, 'montant' => '22000000', 'date_engagement' => '2026-05-04', 'objet' => 'Forage de trois puits (DÉMO Eau)', 'fournisseur_id' => $f->id], $this->par('comptable'));
    }
}
