<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

/* ---------- Public ---------- */
Route::get('/', [C\PublicController::class, 'accueil'])->name('accueil');

Route::middleware('guest')->group(function () {
    Route::get('connexion', [C\AuthController::class, 'formulaire'])->name('connexion');
    Route::post('connexion', [C\AuthController::class, 'connecter'])->middleware('throttle:connexion');
    Route::get('connexion/code', [C\AuthController::class, 'formulaireCode'])->name('connexion.code');
    Route::post('connexion/code', [C\AuthController::class, 'verifierCode'])->middleware('throttle:6,1');
    Route::get('inscription', [C\PublicController::class, 'formulaireInscription'])->name('inscription');
    Route::post('inscription', [C\PublicController::class, 'inscrire'])->middleware('throttle:inscription');
});

Route::middleware('auth')->group(function () {
    Route::post('deconnexion', [C\AuthController::class, 'deconnecter'])->name('deconnexion');
    Route::get('profil', [C\ProfilController::class, 'edit'])->name('profil');
    Route::put('profil/mot-de-passe', [C\ProfilController::class, 'motDePasse'])->name('profil.mot-de-passe');
    Route::post('profil/double-authentification', [C\ProfilController::class, 'preparerTotp'])->name('profil.totp.preparer');
    Route::put('profil/double-authentification', [C\ProfilController::class, 'activerTotp'])->name('profil.totp.activer');
    Route::delete('profil/double-authentification', [C\ProfilController::class, 'desactiverTotp'])->name('profil.totp.desactiver');

    /* ---------- Plateforme (Super Administrateur) ---------- */
    Route::middleware('super')->prefix('plateforme')->name('plateforme.')->group(function () {
        Route::get('tableau-de-bord', [C\PlateformeController::class, 'tableau'])->name('tableau');
        Route::get('organisations', [C\PlateformeController::class, 'index'])->name('organisations.index');
        Route::get('organisations/{id}', [C\PlateformeController::class, 'show'])->name('organisations.show');
        Route::post('organisations/{id}/approuver', [C\PlateformeController::class, 'approuver'])->name('organisations.approuver');
        Route::post('organisations/{id}/decision', [C\PlateformeController::class, 'decision'])->name('organisations.decision');
        Route::get('journal', [C\PlateformeController::class, 'journal'])->name('journal');
        Route::post('organisations/{id}/entrer', [C\PlateformeController::class, 'entrer'])->name('organisations.entrer');
        Route::delete('organisation-active', [C\PlateformeController::class, 'quitter'])->name('organisations.quitter');
    });

    /* ---------- Espace d'une organisation ---------- */
    Route::middleware('organisation')->group(function () {
        Route::get('tableau-de-bord', [C\TableauDeBordController::class, 'index'])->name('tableau-de-bord');

        Route::get('guides/{profil}', [C\GuideController::class, 'telecharger'])->name('guide')->whereIn('profil', array_keys(config('guides')));

        /* Administration */
        Route::prefix('administration')->name('admin.')->group(function () {
            Route::middleware('can:organisation.gerer')->group(function () {
                Route::get('organisation', [C\Admin\OrganisationController::class, 'edit'])->name('organisation');
                Route::put('organisation', [C\Admin\OrganisationController::class, 'update'])->name('organisation.update');
            });
            Route::get('logo', [C\Admin\OrganisationController::class, 'logo'])->name('organisation.logo');
            Route::resource('utilisateurs', C\Admin\UtilisateurController::class)->except(['show', 'destroy'])->parameters(['utilisateurs' => 'utilisateur'])->middleware('can:utilisateurs.gerer');
        });

        /* Référentiels (directions, services, exercices, bailleurs, sources, fournisseurs, comptes, catégories, PIP) */
        Route::get('referentiels/{ref}', [C\ReferentielController::class, 'index'])->name('referentiels.index');
        Route::get('referentiels/{ref}/creer', [C\ReferentielController::class, 'create'])->name('referentiels.create');
        Route::post('referentiels/{ref}', [C\ReferentielController::class, 'store'])->name('referentiels.store');
        Route::get('referentiels/{ref}/{id}/modifier', [C\ReferentielController::class, 'edit'])->name('referentiels.edit');
        Route::put('referentiels/{ref}/{id}', [C\ReferentielController::class, 'update'])->name('referentiels.update');
        Route::get('fournisseurs/{fournisseur}', [C\FournisseurController::class, 'show'])->name('fournisseurs.show')->middleware('can:fournisseurs.consulter');
        Route::get('beneficiaires/{beneficiaire}', [C\BeneficiaireController::class, 'show'])->name('beneficiaires.show')->middleware('can:fournisseurs.consulter');
        Route::post('fournisseurs/{fournisseur}/coordonnees', [C\FournisseurController::class, 'coordonnees'])->name('fournisseurs.coordonnees')->middleware('can:fournisseurs.coordonnees_bancaires');
        Route::put('fournisseurs/{fournisseur}/coordonnees', [C\FournisseurController::class, 'majCoordonnees'])->name('fournisseurs.coordonnees.update')->middleware('can:fournisseurs.coordonnees_bancaires');

        /* Circuits de la dépense (lot 5) : droits vérifiés par CircuitPolicy */
        Route::get('circuits', [C\CircuitController::class, 'index'])->name('circuits.index');
        Route::post('circuits', [C\CircuitController::class, 'store'])->name('circuits.store');
        Route::get('circuits/{circuit}', [C\CircuitController::class, 'show'])->name('circuits.show');
        Route::put('circuits/{circuit}', [C\CircuitController::class, 'update'])->name('circuits.update');
        Route::post('circuits/{circuit}/activer', [C\CircuitController::class, 'activer'])->name('circuits.activer');
        Route::post('circuits/{circuit}/versions', [C\CircuitController::class, 'nouvelleVersion'])->name('circuits.versions.store');
        Route::post('circuits/{circuit}/versions/{version}/publier', [C\CircuitController::class, 'publier'])->name('circuits.versions.publier');
        Route::delete('circuits/{circuit}/versions/{version}', [C\CircuitController::class, 'abandonner'])->name('circuits.versions.destroy');
        Route::post('circuits/{circuit}/versions/{version}/phases', [C\CircuitController::class, 'ajouterPhase'])->name('circuits.phases.store');
        Route::put('circuits/{circuit}/phases/{phase}', [C\CircuitController::class, 'modifierPhase'])->name('circuits.phases.update');
        Route::post('circuits/{circuit}/phases/{phase}/deplacer', [C\CircuitController::class, 'deplacerPhase'])->name('circuits.phases.deplacer');
        Route::delete('circuits/{circuit}/phases/{phase}', [C\CircuitController::class, 'retirerPhase'])->name('circuits.phases.destroy');

        /* Projets PIP (lot 2) : droits vérifiés par ProjetPolicy */
        Route::get('projets', [C\ProjetController::class, 'index'])->name('projets.index');
        Route::get('projets/creer', [C\ProjetController::class, 'create'])->name('projets.create');
        Route::post('projets', [C\ProjetController::class, 'store'])->name('projets.store');
        Route::get('projets/{projet}', [C\ProjetController::class, 'show'])->name('projets.show');
        Route::get('projets/{projet}/modifier', [C\ProjetController::class, 'edit'])->name('projets.edit');
        Route::put('projets/{projet}', [C\ProjetController::class, 'update'])->name('projets.update');
        Route::post('projets/{projet}/statut', [C\ProjetController::class, 'statut'])->name('projets.statut');

        /* PTBA */
        Route::middleware('can:ptba.consulter')->group(function () {
            Route::get('ptbas', [C\PtbaController::class, 'index'])->name('ptbas.index');
            Route::get('ptbas/creer', [C\PtbaController::class, 'create'])->name('ptbas.create');
            Route::post('ptbas', [C\PtbaController::class, 'store'])->name('ptbas.store');
            Route::get('ptbas/{ptba}', [C\PtbaController::class, 'show'])->name('ptbas.show');
            Route::get('ptbas/{ptba}/modifier', [C\PtbaController::class, 'edit'])->name('ptbas.edit');
            Route::put('ptbas/{ptba}', [C\PtbaController::class, 'update'])->name('ptbas.update');
            Route::get('ptbas/{ptba}/excel', [C\PtbaController::class, 'excel'])->name('ptbas.excel');
            Route::put('ptbas/{ptba}/elements/{element}/budget', [C\PtbaStructureController::class, 'budgetComposante'])->name('ptbas.elements.budget');
            Route::post('ptbas/{ptba}/action', [C\PtbaController::class, 'action'])->name('ptbas.action');
            Route::get('ptbas/{ptba}/elements/{element}', [C\PtbaStructureController::class, 'element'])->name('ptbas.elements.show');
            Route::get('ptbas/{ptba}/elements-nouveau', [C\PtbaStructureController::class, 'nouvelElement'])->name('ptbas.elements.create');
            Route::post('ptbas/{ptba}/elements', [C\PtbaStructureController::class, 'ajouterElement'])->name('ptbas.elements.store');
            Route::put('ptbas/{ptba}/elements/{element}', [C\PtbaStructureController::class, 'modifierElement'])->name('ptbas.elements.update');
            Route::delete('ptbas/{ptba}/elements/{element}', [C\PtbaStructureController::class, 'retirerElement'])->name('ptbas.elements.destroy');
            /* Budget par source (lot 3) : activité, composante, programmation financière */
            Route::put('ptbas/{ptba}/elements/{element}/budget-activite', [C\PtbaStructureController::class, 'enregistrerBudgetActivite'])->name('ptbas.activites.budget');
            Route::get('ptbas/{ptba}/elements/{element}/programmation', [C\PtbaStructureController::class, 'programmation'])->name('ptbas.activites.programmation');
            Route::put('ptbas/{ptba}/elements/{element}/programmation', [C\PtbaStructureController::class, 'enregistrerProgrammation'])->name('ptbas.activites.programmation.update');
            Route::put('ptbas/{ptba}/elements/{element}/financement', [C\PtbaStructureController::class, 'enregistrerFinancementComposante'])->name('ptbas.composantes.financement');
            Route::post('ptbas/{ptba}/elements/{element}/financement/recalculer', [C\PtbaStructureController::class, 'recalculerFinancementComposante'])->name('ptbas.composantes.financement.recalculer');
            Route::put('ptbas/{ptba}/budget', [C\PtbaStructureController::class, 'budget'])->name('ptbas.budget');
            Route::post('ptbas/{ptba}/elements/{element}/indicateurs', [C\PtbaStructureController::class, 'indicateur'])->name('ptbas.indicateurs.store');
            Route::put('ptbas/{ptba}/elements/{element}/indicateurs/{indicateur}', [C\PtbaStructureController::class, 'indicateur'])->name('ptbas.indicateurs.update');
            Route::delete('ptbas/{ptba}/elements/{element}/indicateurs/{indicateur}', [C\PtbaStructureController::class, 'retirerIndicateur'])->name('ptbas.indicateurs.destroy');
            Route::get('activites', [C\SuiviController::class, 'activites'])->name('activites');
            Route::get('suivi-physique', [C\SuiviController::class, 'index'])->name('suivi');
            Route::get('suivi-physique/ecarts', [C\SuiviController::class, 'ecarts'])->name('suivi.ecarts');
            Route::post('indicateurs/{indicateur}/realisations', [C\SuiviController::class, 'realiser'])->name('realisations.store');
            Route::post('realisations/{realisation}/annuler', [C\SuiviController::class, 'annuler'])->name('realisations.annuler');
            Route::post('activites/{noeud}/statut', [C\SuiviController::class, 'statut'])->name('activites.statut');
        });

        /* TDR : éléments d'exécution des activités */
        Route::middleware('can:tdr.consulter')->group(function () {
            Route::get('tdrs', [C\TdrController::class, 'index'])->name('tdrs.index');
            Route::get('tdrs/creer', [C\TdrController::class, 'create'])->name('tdrs.create');
            Route::post('tdrs', [C\TdrController::class, 'store'])->name('tdrs.store');
            Route::get('tdrs/{tdr}', [C\TdrController::class, 'show'])->name('tdrs.show');
            Route::get('tdrs/{tdr}/pdf', [C\TdrController::class, 'pdf'])->name('tdrs.pdf');
            Route::get('tdrs/{tdr}/modifier', [C\TdrController::class, 'edit'])->name('tdrs.edit');
            Route::put('tdrs/{tdr}', [C\TdrController::class, 'update'])->name('tdrs.update');
            Route::post('tdrs/{tdr}/annuler', [C\TdrController::class, 'annuler'])->name('tdrs.annuler');
        });

        /* Exécution */
        // Dépenses : un écran qui suit les phases du circuit ; les droits fins sont revérifiés par le service.
        Route::middleware('can:engagements.consulter')->group(function () {
            Route::get('depenses', [C\DepenseController::class, 'index'])->name('depenses.index');
            Route::get('depenses/creer', [C\DepenseController::class, 'create'])->name('depenses.create');
            Route::post('depenses', [C\DepenseController::class, 'store'])->name('depenses.store');
            Route::get('depenses/imputation/{ptba}', [C\DepenseController::class, 'imputation'])->name('depenses.imputation');
            Route::get('depenses/{operation}', [C\DepenseController::class, 'show'])->name('depenses.show');
            Route::put('depenses/{operation}', [C\DepenseController::class, 'update'])->name('depenses.update');
            Route::post('depenses/{operation}/phases/{phase}', [C\DepenseController::class, 'saisir'])->name('depenses.saisir');
            Route::put('saisies/{evenement}', [C\DepenseController::class, 'modifierSaisie'])->name('evenements.update');
            Route::get('validations', [C\ValidationController::class, 'index'])->name('validations.index')->middleware('can:depenses.valider');
            Route::post('validations', [C\ValidationController::class, 'lot'])->name('validations.lot')->middleware('can:depenses.valider');
            Route::post('saisies/{evenement}/{action}', [C\DepenseController::class, 'decider'])->name('evenements.decider')->whereIn('action', ['valider', 'rejeter', 'retirer']);
            Route::post('saisies/{evenement}/corriger/{nature}', [C\DepenseController::class, 'corriger'])->name('evenements.corriger')->whereIn('nature', ['rectification', 'annulation']);
        });
        Route::middleware('can:financements.consulter')->group(function () {
            Route::get('mobilisations', [C\MobilisationController::class, 'index'])->name('mobilisations.index');
            Route::get('mobilisations/creer', [C\MobilisationController::class, 'create'])->name('mobilisations.create');
            Route::post('mobilisations', [C\MobilisationController::class, 'store'])->name('mobilisations.store');
            Route::get('mobilisations/{mobilisation}', [C\MobilisationController::class, 'show'])->name('mobilisations.show');
            Route::get('mobilisations/{mobilisation}/modifier', [C\MobilisationController::class, 'edit'])->name('mobilisations.edit');
            Route::put('mobilisations/{mobilisation}', [C\MobilisationController::class, 'update'])->name('mobilisations.update');
            Route::get('financements', [C\ReportingController::class, 'financements'])->name('financements');
        });
        Route::post('operations/{type}/{id}/{action}', [C\OperationController::class, 'agir'])->name('operations.agir')
            ->whereIn('type', ['mobilisation'])
            ->whereIn('action', ['annuler']);

        /* Hors PTBA */
        Route::middleware('can:hors_ptba.consulter')->group(function () {
            Route::get('lignes-hors-ptba', [C\LigneHorsController::class, 'index'])->name('lignes-hors.index');
            Route::get('lignes-hors-ptba/creer', [C\LigneHorsController::class, 'create'])->name('lignes-hors.create');
            Route::post('lignes-hors-ptba', [C\LigneHorsController::class, 'store'])->name('lignes-hors.store');
            Route::get('lignes-hors-ptba/{ligne}', [C\LigneHorsController::class, 'show'])->name('lignes-hors.show');
            Route::put('lignes-hors-ptba/{ligne}', [C\LigneHorsController::class, 'update'])->name('lignes-hors.update');
        });

        /* Marchés */
        Route::middleware('can:marches.consulter')->group(function () {
            Route::get('marches', [C\MarcheController::class, 'index'])->name('marches.index');
            Route::get('marches/creer', [C\MarcheController::class, 'create'])->name('marches.create');
            Route::post('marches', [C\MarcheController::class, 'store'])->name('marches.store');
            Route::get('marches/{marche}', [C\MarcheController::class, 'show'])->name('marches.show');
            Route::get('marches/{marche}/modifier', [C\MarcheController::class, 'edit'])->name('marches.edit');
            Route::put('marches/{marche}', [C\MarcheController::class, 'update'])->name('marches.update');
            Route::post('marches/{marche}/action', [C\MarcheController::class, 'action'])->name('marches.action');
            Route::get('livrables', [C\MarcheController::class, 'livrables'])->name('livrables.index');
            Route::post('livrables/{livrable}', [C\MarcheController::class, 'livrable'])->name('livrables.action');
            Route::get('factures', [C\MarcheController::class, 'factures'])->name('factures.index');
            Route::post('factures/{facture}/annuler', [C\MarcheController::class, 'annulerFacture'])->name('factures.annuler');
        });

        /* Pièces jointes */
        Route::get('notifications', [C\NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/lues', [C\NotificationController::class, 'lues'])->name('notifications.lues');
        Route::post('pieces/{type}/{id}', [C\PieceJointeController::class, 'store'])->name('pieces.store');
        Route::get('pieces/{piece}', [C\PieceJointeController::class, 'show'])->name('pieces.show');
        Route::delete('pieces/{piece}', [C\PieceJointeController::class, 'destroy'])->name('pieces.destroy');

        /* Reporting, échanges, audit */
        Route::middleware('can:reporting.consulter')->group(function () {
            Route::get('situation', [C\ReportingController::class, 'situation'])->name('situation');
            Route::get('situation/activites-sources', [C\ReportingController::class, 'croise'])->name('situation.croise');
            Route::get('situation/consolidation', [C\ReportingController::class, 'consolidation'])->name('situation.consolidation');
            Route::get('situation/detail', [C\ReportingController::class, 'detail'])->name('situation.detail');
            Route::get('etats', [C\ReportingController::class, 'etats'])->name('etats.index');
            Route::get('etats/{etat}', [C\ReportingController::class, 'etat'])->name('etats.show');
        });
        Route::middleware('can:imports.gerer')->group(function () {
            Route::get('imports', [C\ImportController::class, 'index'])->name('imports.index');
            Route::get('imports/modele', [C\ImportController::class, 'modele'])->name('imports.modele');
            Route::post('imports', [C\ImportController::class, 'televerser'])->name('imports.store');
            Route::get('imports/{import}', [C\ImportController::class, 'show'])->name('imports.show');
            Route::post('imports/{import}/valider', [C\ImportController::class, 'valider'])->name('imports.valider');
            Route::get('imports/{import}/rejets', [C\ImportController::class, 'rejets'])->name('imports.rejets');
        });
        Route::middleware('can:audit.consulter')->group(function () {
            Route::get('audit', [C\AuditController::class, 'index'])->name('audit.index');
            Route::get('audit/parcours', [C\AuditController::class, 'parcours'])->name('audit.parcours');
            Route::get('audit/parcours/{operation}', [C\AuditController::class, 'dossier'])->name('audit.dossier');
        });
    });
});
