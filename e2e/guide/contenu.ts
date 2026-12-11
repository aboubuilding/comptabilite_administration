/** Contenu du guide de l'administrateur : textes et écrans à capturer (voir guide.spec.ts). */

import type { Page } from '@playwright/test';
import { imputer, suivant } from '../outils';

/** Avance dans l'assistant de saisie jusqu'à l'étape demandée, avec un exemple sur les données DÉMO. */
async function remplirAssistant(p: Page, etape: number): Promise<void> {
    await imputer(p, 'A1.1', { BM: '300 000', ETAT: '200 000' });
    if (etape > 1) {
        await suivant(p);
        await p.getByLabel('Objet').fill('Atelier de formation des cadres');
    }
    for (let i = 2; i < etape; i++) await suivant(p);
}

export type Etape = {
    legende: string;
    url: string;
    /** Ouvre le premier lien de la page dont le texte correspond. */
    premierLien?: RegExp;
    /** Manipulations à faire avant la capture (assistant en étapes, par exemple). */
    faire?: (p: Page) => Promise<void>;
    /** Clique le premier bouton dont le nom correspond (ouvre une fenêtre, un menu). */
    clic?: string;
    /** Ouvre un groupe du menu principal. */
    menu?: string;
};
export type Chapitre = { titre: string; intro: string; etapes?: string[]; conseil?: string; captures: Etape[] };

export const CHAPITRES: Chapitre[] = [
    {
        titre: 'Se connecter et se repérer',
        intro: 'Chaque personne se connecte avec son courriel et son mot de passe. Après cinq échecs en une minute, le compte est bloqué temporairement. Le <b>menu horizontal</b> ne montre que ce que le profil autorise ; l\'<b>exercice actif</b> se choisit en haut de l\'écran ; la <b>cloche</b> signale les saisies à valider et les décisions prises sur vos saisies. Tous les montants sont en FCFA : « 1 500 000 » et « 1500000,50 » sont acceptés.',
        etapes: ['Ouvrez l\'adresse de l\'application et cliquez sur « Se connecter ».', 'Saisissez courriel et mot de passe (et le code de l\'application d\'authentification si vous l\'avez activée).', 'Vous arrivez sur le tableau de bord de votre organisation.'],
        conseil: 'Il n\'existe que trois profils : Administrateur (tout dans son organisation), Directeur (consulte, exporte, lit le journal) et Comptable (consulte et saisit). Un utilisateur n\'a qu\'un profil, valable pour toute son organisation.',
        captures: [
            { legende: 'Page de connexion', url: '/connexion' },
            { legende: 'Tableau de bord de l\'administrateur : indicateurs, graphiques, saisies à valider, alertes d\'écart', url: '/tableau-de-bord' },
            { legende: 'Le menu « Administration » regroupe tout le paramétrage', url: '/tableau-de-bord', menu: 'Administration' },
        ],
    },
    {
        titre: 'Mettre en route une organisation',
        intro: 'Avant toute saisie, l\'administrateur décrit l\'organisation. Ordre conseillé : identité, directions, services, exercices budgétaires, devises, puis utilisateurs. Un exercice doit être « Ouvert » pour qu\'on puisse y dépenser.',
        etapes: ['<b>Administration → Organisation</b> : nom, sigle, adresse, logo, modes de passation.', '<b>Directions</b> puis <b>Services</b> : le code est unique ; « Ajouter » ouvre une fenêtre.', '<b>Exercices budgétaires</b> : année, dates de début et de fin, statut (préparation → ouvert → clôturé → archivé).', '<b>Devises</b> : XOF est la référence ; ajoutez EUR, USD… avec leur parité.', '<b>Utilisateurs</b> : créez chaque personne et choisissez son profil.'],
        conseil: 'Un code déjà utilisé, une date de fin avant le début ou un exercice qui change de statut dans le mauvais ordre sont refusés, avec un message sous le champ concerné.',
        captures: [
            { legende: 'Identité de l\'organisation', url: '/administration/organisation' },
            { legende: 'Directions', url: '/referentiels/directions' },
            { legende: 'Ajouter une direction (fenêtre)', url: '/referentiels/directions', clic: 'Ajouter' },
            { legende: 'Exercices budgétaires et leur statut', url: '/referentiels/exercices' },
            { legende: 'Devises et parités', url: '/referentiels/devises' },
            { legende: 'Utilisateurs de l\'organisation', url: '/administration/utilisateurs' },
            { legende: 'Création d\'un utilisateur : choix du profil', url: '/administration/utilisateurs/create' },
        ],
    },
    {
        titre: 'Financeurs, fournisseurs et bénéficiaires',
        intro: 'Les référentiels alimentent les budgets et les dépenses. Les <b>bailleurs</b> et les <b>sources de financement</b> servent à budgétiser ; les <b>fournisseurs</b> et les <b>bénéficiaires enregistrés</b> (agents, partenaires, associations, populations) reçoivent les paiements ; les <b>comptes et caisses</b> portent les décaissements.',
        etapes: ['Créez les <b>bailleurs et partenaires</b>, puis les <b>sources de financement</b> (type, bailleur).', 'Créez les <b>fournisseurs</b> et, pour les paiements hors marché, les <b>bénéficiaires</b>.', 'Déclarez les <b>comptes et caisses</b> de décaissement.', 'La fiche d\'un fournisseur ou d\'un bénéficiaire montre ses dépenses : engagé, décaissé et reste.'],
        conseil: 'Une dépense a un fournisseur, ou un bénéficiaire enregistré, ou un libellé libre : jamais deux à la fois. Le nom est conservé sur la dépense : le renommer ensuite ne change pas l\'historique.',
        captures: [
            { legende: 'Bailleurs et partenaires', url: '/referentiels/bailleurs' },
            { legende: 'Sources de financement', url: '/referentiels/sources' },
            { legende: 'Fournisseurs', url: '/referentiels/fournisseurs' },
            { legende: 'Bénéficiaires enregistrés', url: '/referentiels/beneficiaires' },
            { legende: 'Fiche d\'un bénéficiaire : ses dépenses et ses totaux', url: '/referentiels/beneficiaires', premierLien: /Fiche/ },
            { legende: 'Comptes et caisses', url: '/referentiels/comptes-tresorerie' },
        ],
    },
    {
        titre: 'Le PTBA : créer, composer, budgétiser',
        intro: 'Le PTBA se décline en <b>composantes</b> (et sous-composantes) puis <b>activités</b>. Le budget d\'une composante est un plafond : ses activités, ses TDR et ses marchés ne peuvent pas le dépasser. Tout dépassement est refusé avec un message qui nomme le niveau et la source.',
        etapes: ['<b>PTBA → Créer un PTBA</b> : code, exercice, direction, responsable (et projet PIP s\'il y en a un).', 'Menu <b>Actions</b> du PTBA : ajouter une composante, définir le budget total et les contributions par source.', 'Menu <b>Actions</b> d\'une composante : gérer le budget, répartir par source, ajouter une sous-composante ou une activité.', 'Menu <b>Actions</b> d\'une activité : budgétiser par source, programmation financière, résultats attendus, TDR, marché, dépense.', '<b>Figer le budget initial</b> (une seule fois) : les écarts avec le budget actualisé sont ensuite affichés.'],
        conseil: 'Pour augmenter un budget, partez du haut (contribution du PTBA, part de la composante, budget de l\'activité) ; pour le baisser, partez du bas. Un PTBA clôturé n\'accepte plus aucune saisie ; il se rouvre avec un motif.',
        captures: [
            { legende: 'Projets PIP : coût total et un PTBA au plus par exercice', url: '/projets' },
            { legende: 'Liste des PTBA', url: '/ptbas' },
            { legende: 'Création d\'un PTBA', url: '/ptbas/creer' },
            { legende: 'Fiche d\'un PTBA : arbre composantes / activités, barres engagé, ordonnancé, décaissé', url: '/ptbas', premierLien: /PTBA-DPSE-2026/ },
            { legende: 'Le menu « Actions » d\'un niveau de l\'arbre', url: '/ptbas', premierLien: /PTBA-DPSE-2026/, clic: '^Actions du PTBA' },
            { legende: 'Financements par source : budget à chaque niveau et points à vérifier', url: '/financements' },
        ],
    },
    {
        titre: 'Importer et exporter en Excel',
        intro: 'Un PTBA se prépare volontiers dans Excel. L\'import accepte le <b>format ministère</b> (celui de ptba.xlsx, où une ligne « Résultat » devient une sous-composante) et le <b>format détaillé</b> (celui que l\'export produit). <b>Une erreur n\'empêche pas l\'import</b> : les lignes valides sont importées, les autres sont listées avec leur motif.',
        etapes: ['Créez d\'abord le PTBA (vide) puis ouvrez <b>Reporting → Import Excel d\'un PTBA</b>.', 'Téléchargez un modèle, remplissez-le, puis téléversez-le.', 'Lisez la prévisualisation : chaque ligne est « Nouvelle », « Mise à jour », « Inchangée », « Avec réserve » ou « Rejetée ».', 'Confirmez l\'import, puis téléchargez les « Lignes à corriger », corrigez le fichier d\'origine et réimportez-le en entier.'],
        conseil: 'Les plafonds restent bloquants : seul ce qui dépasse est rejeté. Un élément absent du fichier est retiré, sauf s\'il porte des dépenses, TDR, marchés ou réalisations ; tant qu\'une ligne est rejetée, rien n\'est retiré. Rien n\'est jamais créé en double.',
        captures: [
            { legende: 'Import Excel : modèles et historique des imports', url: '/imports' },
        ],
    },
    {
        titre: 'TDR et marchés',
        intro: 'Un <b>TDR</b> (termes de référence) décrit une prestation et plafonne les décaissements qui s\'y rattachent. Un <b>marché</b> franchit des étapes dans l\'ordre (lancement, évaluation, attribution, exécution) ; les dépenses ne sont possibles qu\'après attribution, au profit du titulaire, dans la limite du marché et de ses avenants.',
        etapes: ['Créez le TDR ou le marché depuis l\'activité, ou depuis le menu PTBA / Marchés et tiers.', 'Joignez les fichiers utiles ; le TDR s\'exporte en PDF.', 'Faites avancer le marché étape par étape ; ajoutez avenants, livrables et factures.', 'Rattachez ensuite les dépenses : à un TDR <i>ou</i> à un marché, jamais aux deux.'],
        conseil: 'Un TDR qui a des dépenses en cours ne peut pas être annulé. Le cumul des factures d\'un marché est plafonné.',
        captures: [
            { legende: 'Liste des TDR', url: '/tdrs' },
            { legende: 'Fiche d\'un TDR : barres engagé, ordonnancé, décaissé', url: '/tdrs', premierLien: /./ },
            { legende: 'Marchés et commandes', url: '/marches' },
            { legende: 'Fiche d\'un marché : étapes, avenants, livrables, factures', url: '/marches', premierLien: /./ },
            { legende: 'Mobilisations de fonds (informatives)', url: '/mobilisations' },
        ],
    },
    {
        titre: 'Paramétrer les circuits de la dépense',
        intro: 'Un <b>circuit</b> fixe les phases successives d\'une dépense jusqu\'au décaissement. Chaque organisation en reçoit trois : « Circuit par défaut » (Ordonnancement → Engagement → Décaissement), « Circuit des dépenses hors PIP » et un « Circuit historique » inactif. Une dépense garde le circuit qui était actif à son lancement.',
        etapes: ['<b>Exécution → Circuits de la dépense</b> : ouvrez le circuit à modifier ; sa version s\'affiche en organigramme.', 'Une version publiée ne se modifie plus : cliquez « Nouvelle version » (brouillon copié).', 'Ajoutez, modifiez, montez, descendez ou retirez des phases.', 'Par phase : cochez <b>validation nécessaire</b> si un autre utilisateur doit valider, et listez les <b>pièces exigées</b>.', '« Publier » : l\'ancienne version est retirée ; « Rendre actif » désactive l\'ancien circuit de la même portée.'],
        conseil: 'Contraintes : « Engagement » et « Ordonnancement » au plus une fois ; « Décaissement » exactement une fois et en dernier ; les phases « Autre » (visa, contrôle) se répètent. La validation est décochée par défaut : sans elle, une saisie compte dès son enregistrement.',
        captures: [
            { legende: 'Liste des circuits et de leurs versions', url: '/circuits' },
            { legende: 'Un circuit : phases, validation, pièces exigées, versions', url: '/circuits', premierLien: /DEFAUT/ },
        ],
    },
    {
        titre: 'Saisir et suivre une dépense',
        intro: 'Menu <b>Exécution → Dépenses</b>. Une dépense suit les phases de son circuit. <b>Seul le décaissement consomme les crédits</b> ; les autres phases n\'en réservent aucun. Chaque saisie est contrôlée : une phase ne dépasse jamais la phase précédente validée, les crédits disponibles, le plafond du TDR ou du marché, la date (pas dans le futur, dans l\'exercice) et les pièces exigées.',
        etapes: ['<b>Nouvelle dépense</b>, étape 1 : choisissez le <b>PTBA</b> puis l\'<b>activité</b> (son disponible est affiché), et saisissez le montant pris sur chaque <b>source de financement</b> ; un montant au-delà du disponible est signalé.', 'Étape 2 : l\'objet ; le fournisseur ou bénéficiaire, le TDR ou le marché sont facultatifs. L\'inscription au PIP suit le PTBA : elle n\'est pas demandée.', 'Étapes 3 et 4 : la première phase du circuit (date, pièces, obligatoires si le circuit les exige), puis la vérification et « Enregistrer la dépense ».', 'Sur la fiche, l\'<b>organigramme</b> montre l\'avancement ; un clic sur une phase ouvre sa saisie, répartie source par source. Le tableau « Financement par source » donne le validé et le disponible.', 'Pour une devise étrangère, indiquez le montant dans la devise et le taux : la contre-valeur en FCFA est recalculée par le serveur.', '<b>Corriger</b> une saisie validée : rectification ou annulation, avec un motif d\'au moins 5 caractères ; elle ne s\'efface jamais.'],
        conseil: 'Aucune saisie de dépense n\'est supprimée physiquement. Pour défaire une chaîne, annulez d\'abord le décaissement, puis l\'ordonnancement, puis l\'engagement.',
        captures: [
            { legende: 'Liste des dépenses et leurs filtres', url: '/depenses' },
            { legende: 'Étape 1 — le PTBA, l\'activité et le montant pris sur chaque source', url: '/depenses/creer', faire: (p) => remplirAssistant(p, 1) },
            { legende: 'Étape 2 — l\'objet et les informations facultatives', url: '/depenses/creer', faire: (p) => remplirAssistant(p, 2) },
            { legende: 'Étape 3 — la première saisie du circuit', url: '/depenses/creer', faire: (p) => remplirAssistant(p, 3) },
            { legende: 'Étape 4 — la vérification avant l\'enregistrement', url: '/depenses/creer', faire: (p) => remplirAssistant(p, 4) },
            { legende: 'Fiche d\'une dépense : organigramme du circuit, financement par source, saisies, pièces', url: '/depenses', premierLien: /DEP-/ },
            { legende: 'Parcours d\'une dépense (audit) : de l\'engagement au paiement', url: '/audit/parcours' },
        ],
    },
    {
        titre: 'Valider les saisies et suivre les notifications',
        intro: 'Quand une phase exige une validation, la saisie réserve son montant mais ne compte pas : elle attend un autre utilisateur que son auteur, titulaire de la permission « Valider les saisies ». La file <b>Exécution → Saisies à valider</b> regroupe ces saisies.',
        etapes: ['Cochez une ou plusieurs saisies.', '« Valider la sélection », ou « Rejeter la sélection » avec un motif.', 'Chaque saisie garde ses contrôles : pièces exigées jointes, exercice ouvert ; les refus sont expliqués un à un.', 'La cloche signale les saisies à valider et les décisions prises sur les vôtres ; la page Notifications permet de tout marquer comme lu.'],
        conseil: 'Vos propres saisies sont listées à part : vous ne les validez jamais. Pour essayer, publiez une version de circuit avec « validation nécessaire », saisissez avec un compte comptable, puis validez avec un autre compte.',
        captures: [
            { legende: 'File des saisies à valider', url: '/validations' },
            { legende: 'Notifications', url: '/notifications' },
        ],
    },
    {
        titre: 'Dépenses hors PTBA',
        intro: 'Des dépenses peuvent être engagées hors d\'un PTBA, sur des <b>lignes de crédits hors PTBA</b> classées par catégorie et par rubrique de la nomenclature PIP. Elles suivent le circuit actif de la portée « hors PIP » avec les mêmes contrôles, et n\'entrent jamais dans les taux des PTBA.',
        etapes: ['Créez les <b>catégories de dépenses</b> et consultez la <b>nomenclature PIP</b>.', 'Créez une <b>ligne et ses crédits hors PTBA</b> : les crédits s\'appliquent dès l\'enregistrement.', 'Saisissez les dépenses depuis Exécution → Dépenses (filtre « hors PTBA »).'],
        captures: [
            { legende: 'Lignes et crédits hors PTBA', url: '/lignes-hors-ptba' },
            { legende: 'Dépenses hors PTBA', url: '/depenses?rattachement=hors_ptba' },
            { legende: 'Nomenclature PIP', url: '/referentiels/rubriques-pip' },
        ],
    },
    {
        titre: 'Suivi physique et écarts',
        intro: 'Le suivi physique enregistre les quantités réalisées pour chaque résultat attendu. Le taux d\'une activité est la moyenne de ses résultats pondérée par leur poids ; le taux global est pondéré par le coût des activités. L\'onglet <b>Écarts physique et financier</b> les compare au taux de décaissement et alerte au-delà de 20 points.',
        etapes: ['Sur la fiche d\'une activité, ajoutez ses <b>résultats attendus</b> (unité, cible, poids, programmation mensuelle).', '<b>PTBA → Suivi physique</b> : saisissez les quantités réalisées (ajoutées au cumul), la date effective, un commentaire, une pièce.', 'Une erreur s\'annule avec un motif.', 'Consultez l\'onglet « Écarts physique et financier » : rouge = dépense en avance, orange = physique en avance.'],
        captures: [
            { legende: 'Suivi physique', url: '/suivi-physique' },
            { legende: 'Écarts physique et financier', url: '/suivi-physique/ecarts' },
            { legende: 'Activités : avancement et retards', url: '/activites' },
        ],
    },
    {
        titre: 'Reporting, tableaux de bord et rapports',
        intro: 'Toutes les vues partent des mêmes montants : un total est toujours la somme de son détail, et les taux sont calculés sur les montants cumulés, jamais en moyenne de taux. Un clic sur un montant ouvre la liste des saisies qui le composent.',
        etapes: ['<b>Situation financière</b> : filtrez et regroupez (direction, PTBA, composante, activité, source, bailleur, exercice).', 'Onglets « Activités et sources » et « Consolidation » : lignes et colonnes ont la même somme ; chaque niveau est la somme de ses sous-niveaux.', 'Cliquez sur un montant (crédits, engagé, ordonnancé, décaissé, disponible, en attente) : le détail est paginé, filtrable et exportable.', '<b>Reporting → États et exports</b> : 21 rapports rangés en cinq thèmes, à l\'écran, en Excel et en PDF ; chaque export est journalisé.'],
        conseil: 'Les saisies « en attente de validation » sont affichées à part et ne comptent dans aucun cumul. Disponible = crédits − décaissé (validé ou en attente).',
        captures: [
            { legende: 'Situation financière', url: '/situation' },
            { legende: 'Activités et sources', url: '/situation/activites-sources' },
            { legende: 'Consolidation PTBA → composante → activité', url: '/situation/consolidation' },
            { legende: 'Détail d\'un montant : les saisies qui le composent', url: '/situation?exercice_id=tous', premierLien: /\d{3}/ },
            { legende: 'États et exports, par thème', url: '/etats' },
        ],
    },
    {
        titre: 'Audit et traçabilité',
        intro: 'Le <b>journal d\'audit</b> est en ajout seul : qui, quand, quoi, d\'où (adresse IP), par quelle page, anciennes et nouvelles valeurs, motif. Toute action y laisse une trace : enregistrement, modification, annulation, action refusée, export, téléchargement de pièce. Les actions de l\'administrateur général portent la mention « administrateur général ».',
        etapes: ['<b>Audit → Journal d\'audit</b> : filtrez par utilisateur, action, donnée, période.', '<b>Audit → Parcours d\'une dépense</b> : recherchez une référence ou une transaction pour suivre le dossier du rattachement au paiement.'],
        conseil: 'Le journal ne se modifie pas. Les profils Administrateur et Directeur peuvent le lire ; le Comptable, non.',
        captures: [
            { legende: 'Journal d\'audit', url: '/audit' },
        ],
    },
    {
        titre: 'Votre compte et la sécurité',
        intro: 'Chaque utilisateur change son mot de passe et peut activer la <b>double authentification</b> par application depuis son <b>Profil</b> (la clé se saisit à la main, sans QR code). La réinitialisation d\'un mot de passe oublié se fait par l\'administrateur, depuis Administration → Utilisateurs.',
        etapes: ['Ouvrez votre nom en haut à droite, puis « Profil ».', 'Changez le mot de passe ; activez, si vous le souhaitez, la double authentification.', 'Pour un collègue qui a perdu son accès : Administration → Utilisateurs → modifier.'],
        captures: [
            { legende: 'Profil et double authentification', url: '/profil' },
        ],
    },
];

export const ANNEXE_REGLES: [string, string][] = [
    ['Isolation', 'Chaque organisation ne voit que ses données : fichiers, exports et notifications compris.'],
    ['Montants', 'Calcul décimal exact au centime ; aucun arrondi flottant.'],
    ['Crédits', 'Seul le décaissement consomme les crédits ; il est bloqué au-delà des crédits, du TDR, du marché et des enveloppes par source.'],
    ['Suppression', 'Aucune saisie de dépense n\'est supprimée : correction ou annulation motivée et tracée.'],
    ['Audit', 'Le journal est en ajout seul.'],
    ['Validation', 'Facultative, par phase, décochée par défaut ; l\'auteur d\'une saisie ne la valide jamais.'],
    ['Taux', 'Calculés sur les montants cumulés, jamais en moyenne de taux.'],
];

export const ANNEXE_AIDE: [string, string][] = [
    ['Je ne vois pas un menu', 'Votre profil n\'a pas la permission : vérifiez-le dans Administration → Utilisateurs.'],
    ['« Dépassement » à l\'enregistrement', 'Le message nomme le niveau et la source ; augmentez d\'abord le niveau supérieur (contribution, composante, activité).'],
    ['Impossible de saisir une dépense', 'L\'exercice n\'est pas « Ouvert », le PTBA est clôturé, ou la phase précédente n\'est pas validée.'],
    ['Une saisie ne compte pas', 'Elle attend une validation : consultez « Saisies à valider ».'],
    ['Une erreur sur une saisie validée', 'Rectifier ou annuler, avec un motif ; ne jamais chercher à effacer.'],
    ['Compte bloqué', 'Cinq échecs en une minute : attendre une minute.'],
];
