# Guide utilisateur

L'application sert au **reporting** : il n'y a aucun circuit de validation. **Une saisie compte dès son
enregistrement.** Les contrôles de montants, eux, restent bloquants.

Le menu horizontal ne montre que ce que votre profil autorise. L'exercice actif se choisit en haut de l'écran.
Les montants sont en FCFA ; vous pouvez saisir « 1 500 000 » ou « 1500000,50 ».

## 1. Les trois profils
Chaque utilisateur a un seul profil, valable pour toute son organisation.

| Profil | Peut |
|---|---|
| **Administrateur** | tout faire dans son organisation, y compris les utilisateurs et les paramètres |
| **Directeur** | consulter, exporter, lire le journal d'audit ; aucune saisie |
| **Comptable** | consulter et saisir (PTBA, TDR, marchés, fournisseurs, dépenses, paiements, réalisations, hors PTBA, imports) ; ni utilisateurs, ni paramètres, ni journal d'audit |

**Administrateur général** (compte de la plateforme) : approuve, suspend ou refuse les organisations. Depuis
Plateforme → Organisations → « Entrer dans l'organisation », il agit dans une organisation avec tous les droits ;
un bandeau le rappelle en permanence, « Quitter l'organisation » le ramène à la plateforme. Plateforme → Journal
plateforme : journal de toutes les organisations, filtrable par organisation, utilisateur, action, donnée, période,
et « administrateur général seulement ».

**Guides illustrés (PDF)** : menu **Aide**. Guide du comptable (qui peut saisir des dépenses), guide du directeur
(qui consulte le journal d'audit), guide de l'administrateur (qui gère l'organisation ; il a les trois). Chaque
téléchargement est journalisé. Ils sont produits par `npm run guide:pdf` (captures des données DÉMO, prises avec le
compte du profil) : les régénérer après une évolution notable de l'interface.

## 2. Mise en route (administrateur)
1. Demandez la création de votre organisation depuis la page publique ; la plateforme l'active.
2. **Administration → Organisation** : identité, logo, modes de passation.
3. **Directions**, **Services**, **Exercices budgétaires** (un exercice doit être « Ouvert » pour dépenser).
4. **Utilisateurs** : choisissez le profil de chaque personne.

## 3. Le PTBA
Déclinaison : **PTBA → composantes (et sous-composantes) → activités**.

### 3.0 Projets PIP
**PTBA → Projets PIP** : un projet a un code, une période, un **coût total** et, au plus, **un PTBA par exercice**.
Rattachez un PTBA à son projet dans le champ « Projet PIP » du PTBA (à sa création ou par « Informations ») ; un
PTBA sans projet est « hors projet ». La somme des budgets des PTBA d'un projet ne peut jamais dépasser son coût
total : une saisie, un rattachement ou un import qui le dépasserait est refusé. La fiche du projet donne, par
exercice, le budget, l'engagé et le décaissé, ainsi que le reste à programmer. « Clôturer » (motif obligatoire)
fige le projet : plus de modification ni de nouveau rattachement ; « Rouvrir » le rend modifiable.

### 3.1 Créer
**PTBA → Créer un PTBA** : code, exercice, direction, responsable. Le PTBA est « En cours » et se saisit aussitôt.

### 3.2 Composer, depuis le bouton « Actions » de chaque niveau
| Niveau | Actions |
|---|---|
| PTBA | ajouter une composante, budget total et sources, figer le budget initial, importer, exporter |
| Composante | ajouter une composante (sous-composante), ajouter une activité, **gérer le budget**, **répartir par source**, modifier, retirer |
| Activité | **budgétiser par source**, **programmation financière**, ajouter un TDR, ajouter un marché, engager une dépense, modifier et gérer les résultats attendus, retirer |

### 3.3 Budget d'une composante : un plafond
Le budget de la composante est une enveloppe, contrôlée deux fois. Aucun des deux totaux ne peut la dépasser :
1. les **budgets de ses activités** et les budgets de ses sous-composantes ;
2. les **TDR actifs et marchés non annulés** (avenants compris) de toutes ses activités.

L'écran affiche le budget, le montant réparti, le reste à répartir et le total des TDR et marchés. Il faut fixer
le budget d'une composante avant de budgétiser ses activités ou de leur ajouter un TDR ou un marché.

### 3.4 Budgétiser, source par source
- **Activité** : « Budgétiser par source » (fenêtre sur la fiche de l'activité) : budget de l'activité et crédit de
  chaque source (bailleur). L'activité n'a qu'un budget : il n'y a plus de lignes budgétaires à créer. Les
  crédits ne descendent jamais sous le montant déjà engagé.
- **Composante** : « Répartir par source » fixe la part de chaque source ; le budget de la composante en devient la
  somme. Ses activités et sous-composantes ne peuvent alors pas dépasser, source par source, la part fixée.
  « Recalculer depuis les activités » reprend le cumul de ses activités. Sans répartition, la composante compte
  pour le cumul de ses activités.
- **PTBA** : onglet **Financements par source**, « Définir le budget et les contributions » : budget total et
  contribution annoncée de chaque source. Les composantes ne dépassent pas, source par source, la contribution
  annoncée, et le budget des activités ne dépasse pas le budget total.

Tout dépassement est **refusé** avec un message qui nomme le niveau et la source. Pour augmenter, on part du haut :
contribution du PTBA, puis part de la composante, puis budget de l'activité ; pour baisser, on part du bas.
L'onglet **Financements par source** montre le budget par source à chaque niveau ; un clic sur un code ouvre la
fiche, avec l'engagé, l'ordonnancé et le décaissé par source. Les autres incohérences (contributions inférieures
au budget total, activité sans responsable, etc.) sont listées comme **points à vérifier** et ne bloquent pas.

### 3.4 bis Programmation financière
Menu « Actions » de l'activité → **Programmation financière** : montant prévu au décaissement pour chaque mois.
Elle est facultative et indicative ; sa somme ne dépasse pas le budget de l'activité. L'onglet **Programmation et
suivi** la compare, mois par mois, aux décaissements confirmés.

### 3.5 Résultats attendus
Sur la fiche de l'activité, **Ajouter un résultat attendu** : libellé, unité, cible, poids, puis programmation
mensuelle. Plusieurs par activité. La fiche et l'arbre affichent le réalisé et le taux d'atteinte (plafonné à
100 %). Un résultat qui porte des réalisations ne se retire qu'après leur annulation.

### 3.6 Budget initial, clôture, duplication
- **Figer le budget initial** : photo de référence, prise une seule fois. Le PTBA reste modifiable ; les écarts
  entre budget initial et budget actualisé sont affichés. Une activité ajoutée ensuite est « Non planifiée ».
- **Clôturer** : plus aucune saisie. La **réouverture** est possible, avec un motif.
- **Dupliquer** vers un autre exercice : structure et prévisions, sans TDR, dépenses ni réalisations.

### 3.7 Excel
- **Exporter en Excel** : feuille « PTBA » (composantes et leur répartition par source, activités et leur
  programmation financière mensuelle, résultats attendus, lignes par source, TDR ; les marchés pour information),
  feuille « Exécution » (budgets et montants par niveau), feuille « Aide ». Ce fichier se réimporte tel quel.
- **Exporter en PDF** : bouton « PDF » de la fiche du PTBA (état « PTBA complet » : budget, financement par source
  et reste à financer à chaque niveau). Menu Actions → « Programmation financière (état) » : mois par mois, avec
  le reste à programmer ; chaque état s'exporte aussi en Excel et en PDF.
- **Importer** : créez d'abord le PTBA (vide), puis menu Import Excel. Deux formats sont reconnus
  automatiquement :
  - **format ministère** (bouton « Modèle PTBA (format ministère) », même présentation que `ptba.xlsx`) :
    lignes « Composante 2 : … », « Résultat 2.1 … », « Activité 2.1.1 : … », une colonne de financement par
    source, résultats, indicateurs, unités, cibles, mois de réalisation, acteurs. Correspondances :
    | Dans le fichier | Dans l'application |
    |---|---|
    | Composante 2 | composante C2, budget = somme de ses activités, réparti par source |
    | Résultat 2.1 | sous-composante R2.1 de la composante, qui reçoit ses activités |
    | Activité 2.1.1 | activité A2.1.1 et son budget (un crédit par source non nulle) |
    | Colonne « PNUD (Don) », « Etat »… | source dont le code ou le libellé correspond (PNUD, ETAT) |
    | Indicateur / Unité / Valeur cible | un résultat attendu par indicateur (un par ligne dans la cellule) |
    | Mois cochés | début et fin de l'activité |
    | Résultats, Responsables, Structures | description de l'activité |
    Contrôles : budget prévisionnel = somme des financements, « Total général » = somme des activités, année du
    fichier = année du PTBA, source connue, aucune ligne financée ignorée.
  - **format détaillé** (bouton « Modèle détaillé », ou un PTBA exporté) : lignes budgétaires et TDR. Les
    lignes d'une même activité sont cumulées, source par source, dans le budget de l'activité. Lignes
    « Répartition par source » (une par source) : répartition d'une composante, dont le budget est la somme.
    Colonnes « Prog. janv. » à « Prog. déc. » sur une activité : sa programmation financière.

  Téléversez : le contrôle est immédiat, ligne Excel par ligne Excel. **Une erreur n'empêche pas l'import** : les
  lignes valides sont importées, les autres sont marquées « Rejetée » avec leur motif (ainsi que celles qui en
  dépendent). Une ligne « Avec réserve » est importée sans la donnée en cause (responsable inconnu, date hors
  période, financement d'une source inconnue…). Les plafonds restent bloquants : seul ce qui dépasse est rejeté.
  « Lignes à corriger (Excel) » télécharge la liste ; corrigez **le fichier d'origine** et réimportez-le en entier.
- **Format ministère** : une ligne « Résultat » devient une **sous-composante** (code « R2.1 ») qui reçoit ses
  activités. Dans un PTBA importé auparavant, les activités restent où elles sont : un import ne déplace rien.
- **Réimport** : le fichier décrit **tout** le PTBA. Chaque élément est reconnu par son code ; la
  prévisualisation dit, ligne par ligne, s'il est « Nouvelle », « Mise à jour » (ancienne et nouvelle valeur) ou
  « Inchangée ». Rien n'est jamais créé en double. Un élément du PTBA **absent du fichier est retiré** (carte
  « Retirés du PTBA »), sauf s'il porte des dépenses, des TDR, des marchés ou des réalisations : il est alors
  conservé. **Tant qu'une ligne est rejetée, rien n'est retiré.** Un import ne déplace pas un élément sous un autre
  parent et ne modifie pas un TDR existant. Pour corriger un PTBA : exportez-le, modifiez le fichier, réimportez-le.
- Option « Aligner le budget total et les contributions sur le fichier » : le budget total et les contributions
  par source deviennent ceux des activités importées. Sans elle, ils restent inchangés et plafonnent l'import.
- Une composante sans lignes « Répartition par source » : nouvelle, elle reçoit le cumul de ses activités ;
  existante, elle garde sa répartition si celle-ci égale encore son budget. Les marchés, la programmation physique
  et les dépenses ne sont pas importés.

## 4. TDR et marchés : l'exécution d'une activité
Un **TDR** est une fiche (intitulé, montant, période, responsable, contexte, objectifs, résultats attendus,
méthodologie), avec fichiers joints et PDF. Il s'utilise dès son enregistrement.

La liste des TDR, l'arbre du PTBA et la fiche d'activité montrent pour chacun trois barres : **engagé,
ordonnancé, décaissé**. Le montant du TDR plafonne les **décaissements** des dépenses qui s'y rattachent (les phases
précédentes peuvent le dépasser, sans effet sur les crédits). Un TDR avec des dépenses en cours ne s'annule pas.

**Marchés** : créez-les depuis l'activité ou le menu, franchissez les étapes (lancement, évaluation,
attribution, exécution) dans l'ordre. Les dépenses ne sont possibles qu'après attribution, au profit du
titulaire ; leurs décaissements restent dans la limite du marché et de ses avenants. Le cumul des factures est plafonné.

Rattacher une dépense à un TDR ou à un marché est facultatif ; jamais les deux à la fois.

## 5. La dépense
Menu **Exécution → Dépenses**. Une dépense suit les phases du circuit actif au moment de son lancement (par défaut :
Ordonnancement → Engagement → Décaissement) ; elle garde ce circuit même s'il change ensuite.

1. **Nouvelle dépense** (du PTBA) : un assistant en quatre étapes.
   - **Imputation** : le PTBA, puis l'activité (budget et disponible affichés). Un tableau par source montre
     l'affecté, le décaissé, l'en-attente, l'engagé non décaissé (information) et le disponible : saisissez le
     **montant pris sur chaque source**.
   - **Objet** et, facultativement, fournisseur ou bénéficiaire (sinon « Non précisé »), TDR ou marché de l'activité.
     L'inscription au PIP suit l'activité ou le projet du PTBA : elle n'est pas demandée.
   - **Première phase** du circuit : date, informations propres à la phase, pièces (obligatoires si le circuit les exige).
   - **Vérification**, puis « Enregistrer la dépense ». La fiche s'ouvre.
2. Sur la fiche, l'**organigramme** montre l'avancement du circuit (un clic sur une phase ouverte lance sa saisie),
   le tableau **Financement par source** le validé et le disponible de chaque source, et le tableau **Phases du
   circuit** le validé, l'en-attente et le reste saisissable. Plusieurs saisies par phase sont possibles.

Une dépense financée par plusieurs sources reste **une seule dépense** (une référence, un circuit). Chaque saisie se
répartit par source ; elle se valide, se rejette, se modifie ou se retire d'un bloc, et se rectifie ou s'annule source
par source. Les pièces et la référence de transaction sont communes à la saisie.

| Contrôle bloquant | Quand |
|---|---|
| Une phase ne dépasse jamais le montant validé de la phase précédente de la même dépense, source par source | à chaque saisie |
| Crédits disponibles de chaque source (crédits − décaissé, décaissements en attente compris) | première saisie et décaissement |
| Plafond du TDR, du marché et de ses avenants | décaissement |
| Date : pas dans le futur, dans l'exercice, pas avant la phase précédente | à chaque saisie |
| Référence de transaction unique par compte (sauf espèces) | décaissement |
| Pièces exigées par la phase dans le circuit | à chaque saisie |

- **Seul le décaissement consomme les crédits.** Les autres phases ne réservent rien.
- **Validation** : si la phase l'exige dans le circuit, la saisie reste « En attente de validation » et ne compte
  qu'une fois validée par un autre utilisateur que son auteur (permission « Valider les saisies »). En attente, son
  auteur peut la modifier ou la retirer ; le valideur peut la valider ou la rejeter avec un motif. Un décaissement
  en attente réserve déjà son montant sur les crédits. Le bouton **À valider** de la liste regroupe ces saisies.
- **Pièces** : obligatoires seulement pour les natures exigées par la phase ; sinon facultatives. Elles se joignent
  à la saisie ou ensuite, sur la fiche (une pièce exigée ne se retire pas si c'est la dernière).
- Les **mobilisations** (fonds reçus) informent les rapports ; elles ne bloquent aucun décaissement.

### Saisir en devise
Chaque saisie a une **devise** (FCFA par défaut). Pour une autre devise (EUR, USD…), indiquez le montant dans cette
devise et le **taux de change** (FCFA pour 1 unité) : il est prérempli par la parité de la devise si elle en a une
(l'euro : 655,957), et reste modifiable. L'écran affiche la contre-valeur à titre indicatif ; le serveur la recalcule
(montant × taux, arrondi au centime) et c'est elle, en **FCFA**, qui compte partout : crédits, plafonds, phases,
états, tableaux de bord.
- Les phases d'une même dépense peuvent être dans des devises ou à des taux différents ; elles se comparent en FCFA.
- Une **rectification** ou une **annulation** garde la devise et le taux de la saisie corrigée : le nouveau montant
  s'exprime dans cette devise.
- La fiche et le parcours montrent « 1 000 EUR × 655,957 » sous le montant en FCFA.
- **Administration → Devises** (administrateur) : ajouter une devise, régler sa parité, la désactiver. XOF reste la
  référence (code, parité 1 et actif non modifiables) ; une devise désactivée n'est plus proposée à la saisie.

### Circuits de la dépense (menu Exécution → Circuits de la dépense)
Un circuit fixe les phases successives d'une dépense, jusqu'au décaissement. Chaque organisation en reçoit trois :
« Circuit par défaut » (dépenses du PTBA : Ordonnancement → Engagement → Décaissement, actif), « Circuit des
dépenses hors PIP » (même ordre, actif) et « Circuit historique » (Engagement → Mandatement → Décaissement, inactif,
réservé aux dépenses d'un ancien circuit).
- Tous les profils consultent ; seul l'administrateur paramètre (chaque action est journalisée).
- Une **version publiée ne se modifie plus**. Pour changer un circuit : « Nouvelle version » (brouillon copié de la
  version publiée), modifier ses phases (ajouter, modifier, monter, descendre, retirer), puis « Publier ». La
  version précédente devient « Retirée » ; les dépenses lancées sous elle la garderont. « Abandonner le brouillon »
  efface un brouillon jamais publié.
- Phases : « Engagement » et « Ordonnancement » au plus une fois, « Décaissement » exactement une fois et en
  dernier ; les phases « Autre » (visa, contrôle…) se répètent.
- Par phase : **validation nécessaire** (décochée par défaut ; cochée, la saisie attendra la validation d'un autre
  utilisateur que son auteur) et **pièces exigées** (natures de pièce sans lesquelles la saisie est refusée).
- Un seul circuit actif par portée (PTBA, hors PIP) : « Rendre actif » désactive l'ancien.

### Valider les saisies (Exécution → Saisies à valider)
Quand une phase du circuit exige une validation, la saisie réserve son montant mais ne compte pas. La file regroupe
les saisies que vous pouvez valider : cochez-en une ou plusieurs puis « Valider la sélection », ou « Rejeter la
sélection » avec un motif. Chaque saisie garde ses contrôles : vous ne validez jamais vos propres saisies (elles sont
listées à part), les pièces exigées doivent être jointes, l'exercice doit être ouvert ; les refus sont expliqués
un à un. La cloche de l'en-tête signale les saisies à valider et les décisions prises sur les vôtres ; la page
Notifications les liste et permet de tout marquer comme lu.

### Corriger ou annuler
Une saisie validée ne se modifie plus et ne s'efface jamais : elle se corrige par une nouvelle saisie datée et motivée.
- **Rectifier** : indiquez le nouveau montant ; l'écart est enregistré à la date de la rectification.
- **Annuler** : le montant net de la saisie est retiré à la date de l'annulation ; la saisie reste visible.
- Motif obligatoire (5 caractères au moins) ; la date ne précède pas celle de la saisie corrigée. Si la phase exige
  une validation, la correction l'attend aussi.
- Une correction ne fait jamais dépasser la phase suivante : annulez d'abord le décaissement, puis l'engagement.
- **Modifier les informations** (objet, bénéficiaire, description) ne touche pas aux montants.

### Fournisseurs et bénéficiaires
Une dépense est faite au nom d'un **fournisseur** (Marchés et tiers → Fournisseurs), d'un **bénéficiaire enregistré**
(Marchés et tiers → Bénéficiaires : agent, partenaire, association, population) ou, à défaut, d'un libellé libre —
jamais de deux à la fois. Le nom est conservé sur la dépense : le renommer ensuite ne change pas l'historique. La fiche
d'un fournisseur ou d'un bénéficiaire montre ses dépenses, l'engagé, le décaissé et le reste. L'état « Paiements par
fournisseur et bénéficiaire » totalise par tiers, avec les mêmes totaux que la situation.

## 6. Dépenses hors PTBA
1. **Lignes et crédits hors PTBA** : les crédits s'appliquent dès l'enregistrement.
2. **Dépenses hors PTBA** : circuit actif de la portée « hors PIP », mêmes contrôles.

Elles n'entrent jamais dans les taux des PTBA. L'inscription au **PIP** reste une information distincte, qui
sert de filtre.

## 7. Suivi physique
**PTBA → Suivi physique** : quantités réalisées (ajoutées au cumul), date effective, commentaire, pièce.
Une erreur s'annule avec un motif. Taux d'une activité = moyenne de ses résultats pondérée par leur poids ;
taux global = moyenne pondérée par le coût des activités. Les activités sans résultat attendu sont exclues.

### Écarts physique et financier
Onglet « Écarts physique et financier » du suivi physique : pour chaque activité, composante et pour le PTBA, le
taux physique (résultats attendus réalisés, pondéré par le coût), le taux financier (décaissé validé / coût prévu,
sur les montants cumulés) et l'écart en points. Une alerte s'affiche au-delà de 20 points : « Dépense en avance sur le
physique » (rouge) ou « Physique en avance sur la dépense » (orange). Les activités sans cible sont listées mais
n'entrent pas dans la comparaison. L'état « Écarts physique et financier » s'exporte en Excel et en PDF.


## 8. Reporting
- **Tableau de bord** : cliquez sur un indicateur pour ouvrir son détail.
- **Situation financière** : filtres et regroupement (direction, PTBA, composante, activité, source, bailleur,
  exercice, ligne). Chaque total est la somme de son détail.
- **Détail au clic** : sur la situation, le suivi par activité et source et la consolidation, cliquez sur un montant
  (crédits, engagé, ordonnancé, décaissé, disponible, en attente) : une page liste les saisies qui le composent
  (dépense, phase, nature, date, ligne, source, bénéficiaire, montant saisi et en FCFA, statut), avec un lien vers la
  fiche de la dépense. Le total en bas de page est le montant sur lequel vous avez cliqué ; la liste est paginée, se
  filtre comme la situation et s'exporte en Excel et en PDF (sauf le disponible, qui est une différence).
- **Activités et sources** (onglet de la situation) : une ligne par activité, et pour chaque source ses crédits,
  engagé, décaissé et disponible, puis le total de l'activité. Lignes et colonnes ont la même somme.
- **Consolidation** (autre onglet) : PTBA → composante → activité, que l'on replie ou déplie. Chaque niveau est la
  somme de ses sous-niveaux ; les taux sont calculés sur les montants cumulés, jamais en moyenne de taux. Une ligne
  « Rattaché directement » apparaît quand des crédits sont posés sur un niveau qui a aussi des sous-niveaux ; les
  dépenses hors PTBA forment leur propre branche.
- **En attente** : décaissements saisis mais pas encore validés. Leur montant est réservé, il ne compte dans aucun
  cumul et s'affiche à part.
- **Graphiques** du tableau de bord : cliquez sur un segment (mois, direction, source, PTBA ou hors PTBA) pour ouvrir
  la situation filtrée sur ce segment. Les mois n'ouvrent la situation que si un exercice est choisi.
- **États et exports** : à l'écran, en Excel et en PDF, avec les mêmes totaux, dont « Budget initial et budget
  actualisé », « Dépenses par rubrique PIP », « Suivi par activité et par source » et « Consolidation PTBA, composante, activité ».

| Indicateur | Définition |
|---|---|
| Disponible | crédits − décaissé (validé, et en attente de validation) |
| Taux d'engagement, d'ordonnancement, de décaissement | montant validé cumulé de la phase / crédits |
| « — » | dénominateur nul |

### Tableaux de bord
- **Organisation** : indicateurs cliquables, graphiques cliquables, saisies à valider, montant en attente de
  validation, activités en retard et activités dont l'avancement financier s'écarte du physique.
- **Plateforme** (administrateur général, menu Plateforme → Tableau de bord) : organisations par statut, demandes
  à traiter, activité récente, exécution consolidée et par organisation. Chaque consultation est journalisée.

### Rapports (Reporting → États et exports)
Rangés par thème : Planification, Financement, Exécution des dépenses (dont « Saisies en attente de validation »,
« Paiements par fournisseur et bénéficiaire », « Dépenses en devises »), Hors PTBA et PIP, Suivi et consolidation.
Chaque rapport s'affiche, puis s'exporte en Excel ou en PDF avec les mêmes totaux ; l'export est journalisé.

## 9. Audit (administrateur et directeur)
**Journal d'audit** : qui, quand, quoi, d'où (adresse IP), par quelle page, anciennes et nouvelles valeurs, motif ;
non modifiable. Toute action y laisse une trace : enregistrement, modification, annulation, action refusée, export,
téléchargement de pièce. Les actions de l'administrateur général portent la mention « administrateur général ».
**Parcours d'une dépense** : recherchez une référence ou une transaction, du rattachement au paiement.

## 10. Votre compte
**Profil** : mot de passe et double authentification par application (facultative). La clé se saisit à la main
(pas de QR code). En cas de téléphone perdu, contactez l'exploitant. La réinitialisation d'un mot de passe se
fait par l'administrateur.

**Administrateur général** (plateforme) : il peut consulter et modifier les données de toutes les organisations.
Chacune de ses actions est inscrite au journal de l'organisation concernée avec la mention « administrateur général ».
