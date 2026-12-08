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
fiche, avec l'engagé, le mandaté et le décaissé par source. Les autres incohérences (contributions inférieures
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
    | Résultat 2.1 | non importé (présentation) ; ses activités vont dans la composante |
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

  Téléversez : le contrôle est immédiat, ligne Excel par ligne Excel. Si tout est correct, « Importer dans le
  PTBA » écrit tout ; à la moindre erreur, rien n'est écrit. Le suivi (TDR, engagements, paiements,
  réalisations des résultats) se fait ensuite sur les activités et lignes créées.
- **Réimport** : le fichier décrit **tout** le PTBA. Chaque élément est reconnu par son code ; la
  prévisualisation dit, ligne par ligne, s'il est « Nouvelle », « Mise à jour » (ancienne et nouvelle valeur) ou
  « Inchangée ». Rien n'est jamais créé en double. Un élément du PTBA **absent du fichier est retiré** (carte
  « Retirés du PTBA ») ; l'import est refusé si cet élément porte déjà des dépenses engagées, des TDR, des marchés
  ou des réalisations. Un import ne déplace pas un élément sous un autre parent et ne modifie pas un TDR existant.
  Pour corriger un PTBA : exportez-le, modifiez le fichier, réimportez-le.
- Option « Aligner le budget total et les contributions sur le fichier » : le budget total et les contributions
  par source deviennent ceux des activités importées. Sans elle, ils restent inchangés et doivent couvrir le fichier.
- Une composante sans lignes « Répartition par source » : nouvelle, elle reçoit le cumul de ses activités ;
  existante, elle garde sa répartition si celle-ci égale encore son budget. Les marchés, la programmation physique
  et les dépenses ne sont pas importés.

## 4. TDR et marchés : l'exécution d'une activité
Un **TDR** est une fiche (intitulé, montant, période, responsable, contexte, objectifs, résultats attendus,
méthodologie), avec fichiers joints et PDF. Il s'utilise dès son enregistrement.

La liste des TDR, l'arbre du PTBA et la fiche d'activité montrent pour chacun trois barres : **engagé,
mandaté, décaissé**. Le montant du TDR plafonne les engagements qui s'y rattachent. Un TDR avec des engagements
actifs ne s'annule pas.

**Marchés** : créez-les depuis l'activité ou le menu, franchissez les étapes (lancement, évaluation,
attribution, exécution) dans l'ordre. Les engagements ne sont possibles qu'après attribution, au profit du
titulaire, dans la limite du marché et de ses avenants. Le cumul des factures est plafonné.

Rattacher un engagement à un TDR ou à un marché est facultatif ; jamais les deux à la fois.

## 5. La dépense

| Étape | Saisie | Contrôle bloquant |
|---|---|---|
| Engagement | ligne et source, montant, objet, bénéficiaire | crédits disponibles ; plafond du TDR ou du marché |
| Mandat (depuis l'engagement) | montant, service fait (date et constat) | cumul ≤ engagement net |
| Paiement (depuis le mandat) | montant, mode, compte, référence de transaction | cumul ≤ mandat ; référence unique par compte |

- Les pièces justificatives se joignent sur la fiche ; elles sont conseillées, pas obligatoires.
- **Dégagement** : libère le reliquat non mandaté d'un engagement.
- Les **mobilisations** (fonds reçus) informent les rapports ; elles ne bloquent aucun paiement.

### Circuits de la dépense (menu Exécution → Circuits de la dépense)
Un circuit fixe les phases successives d'une dépense, jusqu'au décaissement. Chaque organisation en reçoit trois :
« Circuit par défaut » (dépenses du PTBA : Ordonnancement → Engagement → Décaissement, actif), « Circuit des
dépenses hors PIP » (même ordre, actif) et « Circuit historique » (Engagement → Mandatement → Décaissement, inactif,
réservé aux dépenses déjà saisies). **À ce jour, les saisies suivent encore la chaîne du tableau ci-dessus : les
dépenses passeront par les circuits avec les événements d'exécution (lot 6).**
- Tous les profils consultent ; seul l'administrateur paramètre (chaque action est journalisée).
- Une **version publiée ne se modifie plus**. Pour changer un circuit : « Nouvelle version » (brouillon copié de la
  version publiée), modifier ses phases (ajouter, modifier, monter, descendre, retirer), puis « Publier ». La
  version précédente devient « Retirée » ; les dépenses lancées sous elle la garderont. « Abandonner le brouillon »
  efface un brouillon jamais publié.
- Phases : « Engagement » et « Ordonnancement » au plus une fois, « Décaissement » exactement une fois et en
  dernier ; les phases « Autre » (visa, contrôle…) se répètent.
- Par phase : **validation nécessaire** (décochée par défaut ; cochée, la saisie attendra la validation d'un autre
  utilisateur que son auteur) et **pièces exigées** (natures de pièce attendues ; le blocage d'une saisie sans ses
  pièces viendra au lot 6).
- Un seul circuit actif par portée (PTBA, hors PIP) : « Rendre actif » désactive l'ancien.

### Corriger ou annuler
- **Modifier** : les plafonds sont revérifiés ; l'ancienne valeur reste dans le journal d'audit. Un montant ne
  descend pas sous ce qui s'appuie sur lui (mandaté, payé).
- **Annuler la saisie** : motif obligatoire. La saisie reste visible et ne compte plus. Ordre imposé : paiement,
  puis mandat, puis engagement.
- Rien n'est jamais effacé.

## 6. Dépenses hors PTBA
1. **Lignes et crédits hors PTBA** : les crédits s'appliquent dès l'enregistrement.
2. **Dépenses hors PTBA** : même chaîne et mêmes contrôles.

Elles n'entrent jamais dans les taux des PTBA. L'inscription au **PIP** reste une information distincte, qui
sert de filtre.

## 7. Suivi physique
**PTBA → Suivi physique** : quantités réalisées (ajoutées au cumul), date effective, commentaire, pièce.
Une erreur s'annule avec un motif. Taux d'une activité = moyenne de ses résultats pondérée par leur poids ;
taux global = moyenne pondérée par le coût des activités. Les activités sans résultat attendu sont exclues.

## 8. Reporting
- **Tableau de bord** : cliquez sur un indicateur pour ouvrir son détail.
- **Situation financière** : filtres et regroupement (direction, PTBA, composante, activité, source, bailleur,
  exercice, ligne). Chaque total est la somme de son détail.
- **États et exports** : à l'écran, en Excel et en PDF, avec les mêmes totaux, dont « Budget initial et budget
  actualisé ».

| Indicateur | Définition |
|---|---|
| Disponible | crédits − engagements non annulés (nets des dégagements) |
| Taux d'engagement, de mandatement, de décaissement | montant cumulé / crédits |
| « — » | dénominateur nul |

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
