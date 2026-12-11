/** Guides du comptable et du directeur : chapitres propres, et chapitres communs repris du guide de l'administrateur. */
import { ANNEXE_AIDE, ANNEXE_REGLES, CHAPITRES } from './contenu';
import type { Chapitre, Etape } from './contenu';

export type Guide = {
    profil: string;
    titre: string;
    accroche: string;
    courriel: string;
    chapitres: Chapitre[];
    regles: [string, string][];
    aide: [string, string][];
};

/** Chapitre du guide de l'administrateur, au besoin avec un autre texte ou moins d'écrans. */
function commun(titre: string, changements: Partial<Chapitre> = {}, sans: RegExp | null = null): Chapitre {
    const c = CHAPITRES.find((x) => x.titre === titre);
    if (!c) throw new Error(`Chapitre inconnu : ${titre}`);
    return { ...c, captures: c.captures.filter((e: Etape) => !sans || !sans.test(e.url)), ...changements };
}

const connexion = (role: string, droits: string): Chapitre => ({
    titre: 'Se connecter et se repérer',
    intro: `Connectez-vous avec votre courriel et votre mot de passe (cinq échecs en une minute bloquent le compte un moment). ${droits} Le <b>menu horizontal</b> ne montre que ce que votre profil autorise ; l'<b>exercice actif</b> se choisit en haut de l'écran ; la <b>cloche</b> signale les saisies à valider et les décisions. Les montants sont en FCFA.`,
    etapes: ['Ouvrez l\'adresse de l\'application et cliquez sur « Se connecter ».', `Vous arrivez sur le tableau de bord ${role}.`, 'Le menu « Aide » donne accès à ce guide.'],
    captures: [
        { legende: 'Page de connexion', url: '/connexion' },
        { legende: 'Tableau de bord : indicateurs et graphiques cliquables', url: '/tableau-de-bord' },
    ],
});

const compte: Chapitre = {
    titre: 'Votre compte et la sécurité',
    intro: 'Depuis votre <b>Profil</b> (votre nom, en haut à droite), changez votre mot de passe et activez au besoin la double authentification par application. En cas de mot de passe oublié, demandez à l\'administrateur de votre organisation de le réinitialiser.',
    captures: [{ legende: 'Profil et double authentification', url: '/profil' }],
};

const COMPTABLE: Guide = {
    profil: 'comptable',
    titre: 'Guide du comptable',
    accroche: 'Préparer le PTBA, saisir les dépenses et suivre l\'exécution',
    courriel: 'comptable@demo.test',
    chapitres: [
        connexion('de votre organisation', 'Le profil <b>Comptable</b> consulte et saisit : PTBA, TDR, marchés, tiers, dépenses, suivi physique, imports. Il ne gère ni les utilisateurs, ni les paramètres, ni le journal d\'audit.'),
        commun('Financeurs, fournisseurs et bénéficiaires'),
        commun('Le PTBA : créer, composer, budgétiser'),
        commun('Importer et exporter en Excel'),
        commun('TDR et marchés'),
        commun('Saisir et suivre une dépense', {}, /^\/audit/),
        commun('Valider les saisies et suivre les notifications'),
        commun('Dépenses hors PTBA'),
        commun('Suivi physique et écarts'),
        commun('Reporting, tableaux de bord et rapports'),
        compte,
    ],
    regles: ANNEXE_REGLES,
    aide: ANNEXE_AIDE.map(([a, b]) => (a === 'Je ne vois pas un menu' ? [a, 'Votre profil ne l\'autorise pas : adressez-vous à l\'administrateur de votre organisation.'] : [a, b]) as [string, string]),
};

const DIRECTEUR: Guide = {
    profil: 'directeur',
    titre: 'Guide du directeur',
    accroche: 'Piloter l\'exécution : tableaux de bord, situation financière, suivi et contrôle',
    courriel: 'directeur@demo.test',
    chapitres: [
        connexion('de votre organisation', 'Le profil <b>Directeur</b> consulte, exporte et lit le journal d\'audit. Il ne saisit rien.'),
        {
            titre: 'Lire le tableau de bord',
            intro: 'Le tableau de bord résume l\'exercice : budget prévisionnel, engagé, ordonnancé, décaissé, en attente de validation, disponible, taux d\'exécution financière et physique, alertes. <b>Cliquez</b> sur un indicateur ou un segment de graphique pour ouvrir le détail qui le compose.',
            etapes: ['Choisissez l\'exercice, la direction, le PTBA, la source ou le bailleur, puis « Filtrer ».', 'Lisez d\'abord les taux et le solde disponible, puis les activités en retard et les écarts physique / financier.', 'Cliquez sur un indicateur pour voir son détail.'],
            conseil: 'Les taux sont calculés sur les montants cumulés, jamais en moyenne de taux. Seul le décaissement consomme les crédits.',
            captures: [{ legende: 'Tableau de bord, tous exercices', url: '/tableau-de-bord?exercice_id=tous' }],
        },
        commun('Reporting, tableaux de bord et rapports', { titre: 'Situation financière et rapports' }),
        {
            titre: 'Consulter les PTBA et les financements',
            intro: 'Chaque PTBA se lit comme un arbre : composantes, sous-composantes, activités, avec pour chacune le budget, l\'engagé, l\'ordonnancé et le décaissé. L\'onglet « Financements par source » montre les contributions et ce qui reste à financer.',
            etapes: ['<b>PTBA → Plans de travail</b> : ouvrez un PTBA.', 'Dépliez les composantes ; cliquez sur un code pour la fiche.', 'Exportez en Excel ou en PDF depuis la fiche.'],
            captures: [
                { legende: 'Projets PIP', url: '/projets' },
                { legende: 'Fiche d\'un PTBA', url: '/ptbas', premierLien: /PTBA-DPSE-2026/ },
                { legende: 'Financements par source', url: '/financements' },
                { legende: 'TDR', url: '/tdrs' },
                { legende: 'Marchés et commandes', url: '/marches' },
            ],
        },
        {
            titre: 'Suivre une dépense',
            intro: 'La liste des dépenses montre l\'avancement de chacune. Sa fiche donne les phases du circuit, les saisies, leurs auteurs, leurs pièces et les corrections : rien n\'est jamais effacé.',
            etapes: ['<b>Exécution → Dépenses</b> : filtrez, puis ouvrez une dépense.', '<b>Audit → Parcours d\'une dépense</b> : recherchez une référence ou une transaction.'],
            captures: [
                { legende: 'Liste des dépenses', url: '/depenses' },
                { legende: 'Fiche d\'une dépense', url: '/depenses', premierLien: /DEP-/ },
                { legende: 'Parcours d\'une dépense', url: '/audit/parcours' },
                { legende: 'Circuits de la dépense (consultation)', url: '/circuits' },
            ],
        },
        commun('Suivi physique et écarts', {
            etapes: ['<b>PTBA → Suivi physique</b> : consultez les réalisations et le taux par activité.', 'Onglet « Écarts physique et financier » : rouge = la dépense est en avance sur le physique, orange = l\'inverse.', '<b>PTBA → Activités</b> : repérez les retards.'],
        }),
        commun('Audit et traçabilité', { conseil: 'Le journal est en ajout seul : il ne se modifie pas.' }),
        compte,
    ],
    regles: ANNEXE_REGLES,
    aide: [
        ['Je ne peux rien saisir', 'C\'est normal : le profil Directeur consulte. La saisie revient au comptable ou à l\'administrateur.'],
        ['Un total me semble faux', 'Cliquez sur le montant : la liste des saisies qui le composent s\'affiche et s\'exporte.'],
        ['Un montant n\'apparaît pas', 'Vérifiez l\'exercice et les filtres ; une saisie en attente de validation ne compte pas encore.'],
        ['Compte bloqué', 'Cinq échecs en une minute : attendre une minute.'],
    ],
};

const ADMINISTRATEUR: Guide = {
    profil: 'administrateur',
    titre: 'Guide de l\'administrateur',
    accroche: 'Prendre en main l\'application, de la mise en route au reporting',
    courriel: 'admin@demo.test',
    chapitres: CHAPITRES,
    regles: ANNEXE_REGLES,
    aide: ANNEXE_AIDE,
};

export const GUIDES: Guide[] = [ADMINISTRATEUR, COMPTABLE, DIRECTEUR];
