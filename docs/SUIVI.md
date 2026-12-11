# Suivi du projet

## Refonte demandée le 2026-12-08 (circuits, événements, projets PIP)
Source : prompt de l'utilisateur du 2026-12-08 (rôle, contraintes, 18 règles métier, lots 0 à 12).
Il l'emporte sur le cahier des charges. **Phase 0 faite et tranchée : [audit.md](audit.md).** Lots 1 à 5 validés.
Six points contredisent des décisions validées (audit §2, état **C**) : validation, niveau Résultat, statuts du PTBA,
accès de l'administrateur général, séparation des tâches, jQuery et AJAX.

Décisions de l'utilisateur (2026-12-08) :
- Hiérarchie : **PTBA → Composante → Activité** (pas de niveau Résultat ; Q2). Évaluation à deux niveaux : activité
  sur ses résultats attendus (livrables, cibles) ; composante par agrégation pondérée par le poids des activités.
- Interface : **jQuery + AJAX** (Q4), paquet npm servi en local, accord donné pour ce nouveau paquet.
- Q1 : aucune validation par défaut ; option « validation nécessaire » par phase du circuit.
- Q3 : circuit par défaut Ordonnancement → Engagement → Décaissement.
- Q5 : administrateur général en lecture et écriture partout ; chaque action journalisée (qui, quoi, quand).
- Q6 : pas de cycle de statut du PTBA ; un PTBA importé vaut version validée.
- Q7 : répartition par source à chaque niveau (PTBA, composante, activité) ; un niveau inférieur s'inscrit dans
  l'enveloppe par source du niveau supérieur quand elle est définie ; l'exécution respecte ces répartitions.
- Q8, Q10, Q11, Q12 : propositions acceptées. Q9 : FCFA par défaut.
- Détail : `audit.md` §8. **Phase 0 close.**

| Lot | Contenu | État |
|---|---|---|
| 0 | Phase 0 : audit et conception | fait, décisions prises le 2026-12-08 |
| 0 | Corrections de sécurité urgentes | aucune faille critique relevée ; Policies et FormRequests proposées au lot 1 |
| 1 | Organisations, utilisateurs, permissions, isolation, audit | validé le 2026-12-08 (« continuer ») ; branche `lot-1-acces-audit` |
| 2 | Exercices et projets PIP | validé le 2026-12-08 (« ok je valide ») ; branche `lot-2-projets` |
| 3 | PTBA, sources de financement, programmation mensuelle | validé le 2026-12-08 (« ok ») ; branche `lot-3-financements` |
| 4 | Import Excel (réimport sans doublons), export Excel et PDF | validé le 2026-12-08 (« OUI j valide ») ; branche `lot-4-import-export` |
| 5 | Circuits paramétrables et versionnés | validé le 2026-12-08 (« ok ») ; branche `lot-5-circuits` |
| 6 | Événements d'exécution, pièces, annulations | 6a validé le 2026-12-08 (« je valide le lot ») ; branche `lot-6-evenements` ; 6b (devises) validé le 2026-12-09 (« ok valide ») ; branche `lot-6b-devises` |
| 7 | Suivi par activité et source, consolidation, détail au clic | validé le 2026-12-09 (« je valide ») ; branche `lot-7-suivi` |
| 8 | Suivi physique | livré le 2026-12-09 sur instruction « finis tous les lots » (pas de plan préalable, décisions ci-dessous) ; branche `lot-8-suivi-physique` |
| 9 | Fournisseurs et bénéficiaires | livré le 2026-12-09, même instruction ; commité avec le lot 8 sur `lot-8-suivi-physique` |
| 10 | Dépenses hors PIP et circuit de validation | livré le 2026-12-09, même instruction ; branche `lot-10-validations` |
| 11 | Tableaux de bord organisation et administrateur | livré le 2026-12-09, même instruction |
| 12 | Rapports Excel et PDF (15) | livré le 2026-12-09, même instruction (liste de 21 rapports ci-dessous, soumise a posteriori) ; les lots 8 à 12 sont sur la branche `lots-8-a-12` |

Méthode : un lot à la fois, plan court validé, branche Git dédiée, tests du lot (nominal, refus, isolation), suite
complète, mise à jour de ce fichier.

### Lot 1 (2026-12-08) : accès et journal
- Administrateur général : entre dans une organisation active ou suspendue (Plateforme → Organisations) et y a
  tous les droits ; bandeau permanent ; « Quitter l'organisation ». Accès d'assistance en lecture seule retiré
  (routes, écran, permission `assistance.gerer`) ; table `acces_assistance` conservée.
- Journal : colonnes `par_administrateur_general`, `methode`, `route` (migration additive). Middleware
  `JournaliserActions` : toute écriture laisse au moins une entrée (« requête » ou « accès refusé » si aucun modèle
  n'a été journalisé), exports et téléchargements journalisés. Journal de la plateforme filtrable.
- Policies : `OrganisationPolicy`, `UserPolicy`, `JournalAuditPolicy`, `PieceJointePolicy`. FormRequests :
  `OrganisationRequest`, `DecisionOrganisationRequest` ; `UtilisateurRequest` passe par la Policy.
- jQuery 3.8 (npm, local) et `resources/js/ajax.js` : formulaires `data-ajax` (CSRF, 422 sous les champs, bouton
  désactivé). Branché sur : utilisateurs, fiche de l'organisation, décision sur une organisation. Les réponses
  JSON passent par `Controller::succes` et le rendu des exceptions métier (422).
- `DemoSeeder` : import de démonstration au format détaillé (comme avant), plus d'accès d'assistance.
- Tests : `tests/Feature/AccesAuditTest.php` (8) ; test d'isolation de l'administrateur général réécrit.
- Restes : les autres contrôleurs gardent leurs validations en ligne et leurs formulaires classiques, à
  convertir au fil des lots.
- Vérifié : Pest 102/102 ; Playwright 16/16 (scénario 03 corrigé : bouton « Modèle détaillé », renommé le 2026-12-07).

### Lot 2 (2026-12-08) : projets PIP
- Décision de l'utilisateur (« A ») : la somme des budgets en vigueur des PTBA d'un projet ne dépasse **jamais** son
  coût total ; tout dépassement est bloqué.
- Table `projets` (code unique par organisation, intitulé, description, rubrique PIP, direction, période, coût total
  `DECIMAL(18,2)`, statut « En cours » / « Clôturé » avec motif). `ptbas.projet_id` facultatif (clé composite avec
  l'organisation) et unicité (organisation, projet, exercice). Permissions `projets.consulter` (tous les profils) et
  `projets.gerer` (administrateur, comptable), ajoutées aux rôles existants par la migration (additive).
- Règles (`ProjetService`) : un PTBA par projet et par exercice ; plusieurs PTBA « hors projet » admis ; l'exercice
  du PTBA chevauche la période du projet ; on ne rattache rien à un projet clôturé, qui ne se modifie plus ; le coût
  total ne descend pas sous le budget programmé ; la période ne se resserre pas en excluant un PTBA rattaché.
  Contrôle du plafond à chaque écriture du budget en vigueur (`StructurePtbaService::ecrire`, donc aussi l'import,
  qui le signale dès la prévisualisation) et à chaque rattachement (`PtbaService::creer/modifier`).
- Ordre des verrous : PTBA → **projet** → ligne → … (noté dans CLAUDE.md, règle 3).
- Écrans : menu PTBA → « Projets PIP » (liste filtrable avec coût, budget programmé, budget de l'exercice) ; fiche
  (PTBA par exercice avec budget, engagé, décaissé ; programmé et reste à programmer ; pièces jointes) ; formulaire
  en page envoyé en AJAX ; clôture et réouverture motivées en fenêtre modale AJAX. Liste des PTBA : colonne
  « Projet PIP » et filtre « PTBA hors projet » ; champ « Projet PIP » dans le formulaire du PTBA.
- `ProjetPolicy`, `ProjetRequest`, `StatutProjetRequest`.
- Tests : `tests/Feature/ProjetTest.php` (6), cas d'import dans `ImportFormatMinistereTest`, scénario E2E
  `e2e/05-projets.spec.ts`.
- Restes : la duplication d'un PTBA ne reprend pas son projet (à rattacher pour le nouvel exercice) ; pas encore de
  projets dans le jeu de démonstration ni dans les états imprimables (lot 12).
- Vérifié : Pest 109/109 ; Playwright 17/17.

### Lot 3 (2026-12-08) : financement par source et programmation financière
- Décisions de l'utilisateur : l'**activité** devient l'unité budgétaire (Q1) ; les données existantes peuvent être
  effacées pour repartir sur cette cohérence (« supprimer les données de tests et recréer de nouvelles données ») ;
  à l'import, la répartition par source d'une composante = cumul de ses activités, modifiable ensuite (Q2) ; baisser
  la part d'une source sous ce que ses activités utilisent est **bloqué** (« on garde le A »).
- Ligne technique : chaque activité budgétée porte **une** ligne budgétaire tenue par le système (code et libellé
  de l'activité, index unique organisation + élément). Les engagements, TDR et marchés s'y rattachent comme avant ;
  l'écran des lignes et ses routes sont retirés. Les lignes restent pour le hors-PTBA ; leur retrait complet est
  prévu au lot 6 (événements d'exécution).
- Migration additive `financement_par_source` : tables `composante_financements` (version, composante, source,
  montant) et `programmations_financieres` (version, activité, mois 1 à 12, montant), `DECIMAL(18,2)`, contraintes
  CHECK, copiées dans les versions figées et à la duplication. Elle refuse de s'appliquer si une activité a déjà
  plusieurs lignes (base à réinitialiser).
- Plafonds (`PlafondsParSource`, contrôlés à chaque écriture du budget, import compris) : répartition d'une
  composante = son budget ; par source, activités et sous-composantes ≤ part de la composante ; somme des
  composantes par source ≤ contribution annoncée au PTBA ; budget des activités ≤ budget total ; programmation
  financière d'une activité ≤ son budget.
- Écrans (fiche d'un élément, fenêtres modales AJAX) : activité « Budgétiser par source » (budget + crédits par
  source, disponible de la composante affiché) et « Programmation financière » (page, 12 mois en deux semestres) ;
  composante « Répartir par source » et « Recalculer depuis les activités ». Carte « Budget et exécution par source »
  (budget, engagé, décaissé par source). Onglet « Financements par source » : tableau à chaque niveau. Onglet
  « Suivi » : programmé et décaissé par mois et par activité.
- Import : une activité déjà budgétée dans le PTBA est refusée (« a déjà un budget ») ; les nouvelles composantes
  reçoivent la répartition cumulée de leurs activités ; une répartition existante est relevée des nouveaux crédits.
- Démonstration : `DemoSeeder` réécrit (budgets par activité, projet `PIP-RCI`, répartition de C1, programmation de
  A1.1 et A1.2 ; l'import « avec erreurs » vise le PTBA principal). Base de travail réinitialisée
  (`migrate:fresh --seed`) avec l'accord de l'utilisateur.
- Tests : `tests/Feature/FinancementSourceTest.php` (7), cas ajoutés dans `HorsPtbaRapportsImportTest`,
  `ImportFormatMinistereTest`, `PagesEtIsolationTest` ; scénario E2E `e2e/06-financement-source.spec.ts` ; scénarios
  02, 03 et 04 adaptés aux codes d'activité.
- Restes : import et export de la programmation financière (lot 4) ; devises (lot 6) ; l'exécution par source
  respecte les crédits de l'activité, la part de la composante n'est contrôlée qu'à la budgétisation.
- Vérifié : Pest 118/118 ; Playwright 18/18.

### Lot 4 (2026-12-08) : réimport sans doublons, export Excel et PDF
- Décision de l'utilisateur (« l'autre choix du retrait ») : un élément du PTBA absent du fichier réimporté est
  **retiré**, à condition que rien n'y soit engagé. Choix fait en conséquence (tout ou rien, règle 3) : s'il porte
  une exécution (engagement actif, TDR, marché, réalisation), l'import entier est refusé avec un message qui le nomme.
- Réimport = synchronisation par code : élément nouveau créé, élément modifié mis à jour (intitulé, dates,
  responsable, description, budget et crédits par source, répartition, cibles, programmation financière), élément
  identique laissé tel quel. Un import ne déplace pas un élément (parent différent : refusé) et ne modifie pas un TDR
  existant ; un TDR absent du fichier n'est pas retiré (pièce d'exécution). Poids, valeur de référence et
  programmation physique d'un résultat attendu sont conservés.
- `StructurePtbaService::enBloc` : les écritures de l'import sont groupées ; planchers, enveloppes, plafonds par
  source et coût du projet sont contrôlés une seule fois, sur le PTBA final (on peut baisser une source et en
  relever une autre dans le même fichier). L'essai à blanc de la prévisualisation applique le même chemin.
- Format détaillé : niveau « Répartition par source » (une ligne par source d'une composante) et colonnes
  « Prog. janv. (FCFA) » à « Prog. déc. (FCFA) » sur les activités. L'export les écrit : un PTBA exporté puis
  réimporté tel quel donne « Inchangée » partout (vérifié sur le PTBA de démonstration complet).
- Option « Aligner le budget total et les contributions sur le fichier » : budget et contributions = ceux des
  activités après import (auparavant : existant + fichier).
- Prévisualisation : colonne « Effet » (Nouvelle, Mise à jour avec l'ancienne et la nouvelle valeur, Inchangée),
  compteurs, carte « Retirés du PTBA (absents du fichier) », confirmation qui annonce le nombre de retraits.
- États : « PTBA complet » réécrit (budget, une colonne par source, reste à financer, à chaque niveau) ; nouvel état
  « Programmation financière mensuelle » (12 mois, programmé, reste à programmer). Excel et PDF ; bouton « PDF »
  sur la fiche du PTBA.
- Tests : `tests/Feature/ReimportTest.php` (6 : réimport identique, mise à jour + ajout + retrait, refus
  (engagé, déplacement, TDR), plafonds de la programmation et de la répartition, isolation, contenu des états) ;
  tests d'import existants adaptés (PTBA vide comme destinataire, retrait refusé après un engagement survenu
  depuis la prévisualisation) ; E2E `e2e/07-reimport.spec.ts` (export puis réimport du PTBA de démonstration) et
  scénario 03 adapté.
- Restes : la modification d'un fichier entre export et réimport n'est testée qu'en Pest (pas de bibliothèque
  d'écriture Excel côté Playwright) ; le format ministère ne porte ni répartition ni programmation financière.
- Vérifié : Pest 123/123 ; Playwright 19/19.

### Lot 5 (2026-12-08) : circuits paramétrables et versionnés
- Décisions de l'utilisateur (« oui » aux trois propositions) : « Décaissement » exactement une fois et en dernier,
  « Engagement » et « Ordonnancement » au plus une fois, « Autre » répétable ; un circuit actif par portée pour toute
  l'organisation (pas de circuit propre à un PTBA) ; une phase indique les natures de pièces attendues, le blocage
  d'une saisie sans ses pièces viendra au lot 6.
- Migration additive `create_circuits_tables` : `circuits` (code unique par organisation, libellé, portée `ptba` ou
  `hors_pip`, actif), `circuit_versions` (numéro, brouillon / publiée / retirée, publiée le et par, retirée le),
  `circuit_phases` (ordre unique dans la version, libellé, type, validation requise décochée par défaut, pièces
  requises). Clés composites avec l'organisation. Permissions `circuits.consulter` (tous les profils) et
  `circuits.gerer` (administrateur) ajoutées aux profils existants.
- Circuits créés pour chaque organisation (`CircuitsParDefaut`, à l'activation et par la migration pour les
  existantes), version 1 publiée, sans validation : DEFAUT (PTBA, actif : Ordonnancement → Engagement →
  Décaissement), HORS-PIP (hors PIP, actif, même ordre), HISTORIQUE (inactif : Engagement → Mandatement →
  Décaissement, pour les dépenses déjà saisies au lot 6).
- `CircuitService` : création (brouillon v1 réduit au décaissement), nouvelle version copiée de la publiée, phases
  (ajout placé avant le décaissement, modification, déplacement, retrait avec renumérotation), publication (contrôle
  des règles, version précédente retirée), abandon d'un brouillon, activation (l'ancien circuit actif de la portée
  devient inactif). Verrou du circuit sur chaque écriture ; une version publiée ou retirée ne change plus.
- Écrans (menu Exécution → Circuits de la dépense, AJAX) : liste par portée (version publiée, phases en vigueur,
  brouillon), fiche avec versions, phases et actions, fenêtres modales pour le circuit et les phases.
  `CircuitPolicy`, `CircuitRequest`, `CircuitPhaseRequest`. Catalogue des natures de pièces : `App\Support\Pieces`.
- Démonstration : version 2 en brouillon du circuit par défaut avec un « Visa du contrôleur financier (DÉMO) » validé.
- Tests : `tests/Feature/CircuitTest.php` (5 : circuits par défaut, parcours AJAX complet, refus, droits par profil,
  isolation) ; pages des circuits dans `PagesEtIsolationTest` (règles d'interface, accès croisé) ; E2E
  `e2e/08-circuits.spec.ts`.
- Restes : les dépenses ne passent pas encore par les circuits (lot 6 : opérations, événements, validation,
  pièces exigées, rattachement des dépenses existantes au circuit historique).
- Vérifié : Pest 128/128 ; Playwright 20/20.

### Lot 6 : décisions de l'utilisateur (2026-12-08)
- « Seule la phase terminale consomme le crédit » : le disponible d'une activité pour une source diminue du seul
  décaissement (phase terminale du circuit), pas des phases précédentes.
- « Pour les dépenses déjà saisies on repart à zéro » : pas de recopie des engagements, mandats et paiements
  existants ; base de travail réinitialisée et démonstration régénérée à la fin du lot.
- « La pièce est obligatoire si, lors de la planification, on a prévu un ajout obligatoire de la pièce » : une
  saisie sur une phase dont le circuit exige des pièces est refusée sans elles ; sinon les pièces restent facultatives.

- Plan révisé confirmé (« oui ») : lot 6a (dépenses par événements sur les circuits), puis 6b (crédits par
  activité × source, devises) après validation.

### Lot 6a (2026-12-08) : dépenses par événements, sur les circuits
- Migration additive `create_operations_evenements` : `operations` (la dépense : référence DEP/DHP, circuit et version
  figés au lancement, ligne, source, PTBA, activité, direction, catégorie, PIP, bénéficiaire, TDR ou marché, objet)
  et `evenements` (une saisie : phase, nature réalisation / rectification / annulation, montant signé, date propre,
  statut en attente / validé / rejeté / retiré, motif, auteur, valideur, facture, compte, mode et référence de
  transaction, service fait). Clés composites avec l'organisation ; référence de transaction unique par compte
  (colonne générée, hors rejets, retraits et corrections) ; déclencheurs interdisant toute suppression.
  Permission `depenses.valider` ajoutée aux profils administrateur et comptable. Les anciennes tables
  (engagements, mandatements, décaissements, dégagements) restent en place, vides, sans suppression.
- Règles (`DepenseService`) : seul le décaissement consomme les crédits (disponible = crédits − décaissé, en attente
  compris) ; la première saisie ne dépasse pas le disponible sans le réduire ; chaque phase reste dans le validé de la
  phase précédente de la même dépense ; plafonds du TDR et du marché vérifiés au décaissement ; dates non futures,
  dans l'exercice, pas avant la phase précédente ; pièces exigées par la phase obligatoires ; validation facultative
  par phase (l'auteur ne valide pas, rejet motivé, retrait par l'auteur) ; rectification ou annulation d'une saisie
  validée, motivée, à sa propre date, sans rendre la phase suivante supérieure. Verrous : PTBA → ligne → source →
  marché → TDR → dépense ; jeton d'idempotence.
- Écran unique « Dépenses » (menu Exécution) : liste filtrable (bouton « À valider »), création, fiche avec phases,
  saisies, actions en fenêtres modales AJAX et pièces par saisie. Remplace les écrans engagements, mandats, paiements
  (contrôleurs, services, modèles et vues retirés). Adaptés : TDR, marchés, fournisseurs, tableau de bord (« Saisies
  à valider »), situation et états (mesures validées par type de phase), indicateurs, cohérence et import du PTBA
  (une activité portant des dépenses ne se retire pas), audit (parcours d'une dépense), libellé « Ordonnancé ».
- Démonstration régénérée (`DemoSeeder`) par le service ; base de travail `gestion_ptba` réinitialisée
  (`migrate:fresh` autorisé pour ce lot) : 13 dépenses, 30 saisies.
- Tests : `tests/Feature/DepenseTest.php` (21 : chaîne, plafonds, validation, pièces exigées, corrections, refus,
  isolation) ; `tests/Concurrence` réécrit (décaissements et rectifications simultanés, double décaissement) ;
  `PagesEtIsolationTest` (écritures croisées et administrateur général sur les saisies) ; E2E `02` réécrit
  (chaîne, plafonds, annulation, rectification, parcours), `01`, `03`, `04` adaptés.
- Incident : MySQL s'est arrêté pendant une exécution (« Out of memory », mémoire libre du poste faible) ;
  relancé, et la requête `dependances()` (EXISTS sur un GROUP BY) simplifiée.
- Non couvert en E2E : la validation (aucun circuit publié de la démonstration ne l'exige) ; couverte par Pest.
- Vérifié : Pest 130/130 ; Playwright 20/20.

- **Validé par l'utilisateur le 2026-12-08 (« je valide le lot »).**

### Lot 6b : décisions de l'utilisateur (2026-12-08, « je valide »)
- Plan accepté : devises par organisation (XOF de référence, EUR à parité fixe 655,957 proposée, USD), saisie en
  devise avec taux et contre-valeur XOF, contrôles et cumuls en XOF ; enveloppe de la composante prouvée par tests.
- A : taux saisi à chaque saisie en devise, prérempli par la parité de la devise si elle en a une, modifiable.
- B : les phases d'une dépense peuvent être dans des devises ou à des taux différents ; la comparaison se fait
  toujours en contre-valeur XOF.
- Écart assumé : les lignes budgétaires techniques des activités restent (pas de retrait prévu).

### Lot 6b (2026-12-09) : devises
- Migration additive `create_devises` : table `devises` (code ISO unique par organisation, libellé, parité facultative,
  référence, actif ; XOF, EUR à 655,957 et USD créés pour chaque organisation existante et à l'activation des
  nouvelles) ; sur `evenements` : `devise_id` (clé composite), `montant_devise` et `taux` `DECIMAL(18,6)`, remplis pour
  l'existant (XOF, taux 1). Contraintes CHECK : taux > 0, montant en devise non nul et positif pour une réalisation,
  XOF seule référence (parité 1, active). Permission `devises.gerer` (administrateur).
- Principe : `evenements.montant` reste la **contre-valeur XOF** (montant en devise × taux, arrondi au centime, demi
  supérieur, `Argent::convertir`) ; tous les contrôles, cumuls, états et exports restent donc en XOF sans changement.
- `DepenseService` : devise (XOF par défaut) et taux à chaque saisie (taux forcé à 1 en XOF ; sinon obligatoire,
  positif, 6 décimales, devise active) ; une correction reprend devise et taux de la saisie corrigée, le nouveau
  montant s'exprimant dans cette devise ; écart en XOF = nouvelle contre-valeur − net, jamais nul. Décision B :
  les phases d'une dépense peuvent changer de devise ou de taux, la comparaison se fait en XOF.
- Écrans : champs Devise, Taux et contre-valeur indicative dans les fenêtres de saisie (module `resources/js/devises.js`,
  calcul en entiers, aucun script en ligne) ; fiche et parcours d'audit montrent « 1 000 EUR × 655,957 » ; référentiel
  « Devises » (Administration, fenêtre modale). Démonstration : un appui technique en euros (engagement et décaissement).
- Enveloppe de la composante : aucune règle nouvelle, elle découle des plafonds du lot 3 (activités ≤ part de la
  composante par source ; crédit jamais sous le décaissé) ; prouvée par un test d'exécution.
- Tests : `tests/Feature/DeviseTest.php` (10 : défauts par organisation, conversion et contrôle en XOF, refus,
  corrections, contraintes en base, référentiel et droits, AJAX et affichage, isolation, enveloppe de la composante) ;
  E2E `e2e/02b-devises.spec.ts` (saisie en euro avec contre-valeur, rectification, gestion des devises) ; E2E 02 et 04
  adaptés au libellé « Montant ».

- Vérifié : Pest 140/140 ; Playwright 22/22. Base de travail `gestion_ptba` réinitialisée et démonstration régénérée.
- Incident sans suite : un run Playwright s'est étendu sur plusieurs heures (poste en veille, `ERR_NETWORK_IO_SUSPENDED`) et
  le scénario 04 a expiré ; relancé seul puis en suite complète, il passe.

- **Validé par l'utilisateur le 2026-12-09 (« ok valide »).**

### Lot 7 : décisions de l'utilisateur (2026-12-09, « je valide vos propositions »)
- Plan accepté. A : le détail au clic s'ouvre dans une page dédiée et paginée (adresse conservable, filtrable, exportable).
  B : les segments des graphiques du tableau de bord sont cliquables et ouvrent la situation filtrée.

### Lot 7 (2026-12-09) : suivi par activité et source, consolidation, détail au clic
- Aucune migration : tout se calcule à partir des saisies existantes (`SituationRepository`, base unique).
- `SituationRepository` : `detailEvenements` et `detailCredits` (paginés, même requête et mêmes filtres que la situation,
  donc total identique) ; nouveaux filtres `ligne_id` et `mesure` ; mesure « attente » (décaissements en attente de
  validation, réservés, hors cumul).
- `SuiviService` : `croise` (activité × source), `arbre` (PTBA → composante → activité ; ligne « Rattaché directement »
  pour que la somme des enfants égale toujours le parent ; branche « Hors PTBA »), `detail`. Taux recalculés sur les cumuls.
- Écrans : onglets « Situation », « Activités et sources », « Consolidation » (arbre repliable) ; chaque montant est un
  lien vers `/situation/detail` ; colonne « En attente » ; libellés « Reste à ordonnancer » et « Reste à décaisser »
  (ils disaient « mandater » et « payer » avant le lot 6). Détail du disponible = crédits − décaissé validé (le réservé
  en attente n'y est pas déduit, il l'est au contrôle de saisie ; une note l'indique).
- États : « Suivi par activité et par source », « Consolidation PTBA, composante, activité » et « Détail d'un montant »
  (technique, absent de la liste), en écran, Excel et PDF, exports tracés. Les anciens liens vers les états
  « engagements », « mandats » et « paiements » sous la situation sont remplacés par le détail au clic.
- Graphiques : `liens` (par segment) et `liensSeries` (par série) dans les données, clic géré dans `resources/js/app.js`.
- Tests : `tests/Feature/SuiviTest.php` (12 : détail égal au montant pour 6 mesures × 6 filtres, saisies et rectifications,
  attente, disponible, croisé, arbre et taux sur cumuls, hors PTBA, pages, refus, exports et journal, graphiques,
  isolation entre organisations) ; `PagesEtIsolationTest` étendu ; E2E `e2e/10-suivi.spec.ts` (3 scénarios).
- Vérifié : Pest complet (un seul échec, celui du catalogue d'états qui ignorait la mesure du nouvel état, corrigé et
  relancé : 5/5 puis suite) ; Playwright 25/25 (24 puis le scénario du graphique relancé après correction du clic).
- Non fait, volontairement : test de charge (audit, ligne 35) ; consolidation entre organisations (lot 11).

- **Validé par l'utilisateur le 2026-12-09 (« je valide »).**

### Instruction du 2026-12-09 : « je préfère que tu finisses tous les lots »
L'utilisateur lève les arrêts de validation entre les lots 8 à 12 et demande, à la fin, un lien de test et des comptes.
Conséquence : plus de plan soumis avant chaque lot ; les choix ci-dessous sont **pris par défaut et à confirmer**.
Les autres contraintes restent (branche, tests, suites complètes, pas de `migrate:fresh` sur la base de travail sauf
accord, aucun nouveau paquet).

### Lot 8 (2026-12-09) : suivi physique
- Existant conservé : résultats attendus, cibles, programmation mensuelle, réalisations annulables avec motif,
  justificatifs, statut d'exécution, alerte de retard.
- Nouveau : `EcartsService` et onglet « Écarts physique et financier » (`/suivi-physique/ecarts`) : par activité,
  composante (sous-composantes comprises) et PTBA, taux physique (pondéré par le coût), taux financier (décaissé validé /
  coût prévu, **montants cumulés**, règle 7), écart en points et alerte. État « Écarts physique et financier » (écran,
  Excel, PDF). Choix par défaut à confirmer : seuil d'alerte **20 points** (`EcartsService::SEUIL`) ; seules les
  activités ayant une cible entrent dans la comparaison.
- Tests : `tests/Feature/SuiviPhysiqueTest.php` (5) ; E2E `e2e/11-suivi-physique.spec.ts`.

### Lot 9 (2026-12-09) : fournisseurs et bénéficiaires
- Migration additive `create_beneficiaires` : table `beneficiaires` (code et nom uniques par organisation, type, identifiant,
  téléphone, adresse, actif) et `operations.beneficiaire_id` facultatif (clé composite). `operations.beneficiaire` reste
  l'instantané du nom : renommer un bénéficiaire ne réécrit pas l'historique.
- Une dépense a un fournisseur, un bénéficiaire enregistré ou un libellé libre, jamais deux à la fois ; un tiers inactif est refusé.
- Référentiel « Bénéficiaires » (droits `fournisseurs.consulter` et `fournisseurs.gerer`, aucune permission nouvelle),
  fiche bénéficiaire (dépenses, engagé, décaissé, reste), lien depuis la fiche de dépense, champ dans la saisie.
- État « Paiements par fournisseur et bénéficiaire » : par tiers, total égal à la situation (texte libre regroupé sur son libellé).
- Démonstration : deux bénéficiaires et une dépense « Appui aux associations locales ».
- Tests : `tests/Feature/BeneficiaireTest.php` (5) ; E2E `e2e/12-beneficiaires.spec.ts` ; pages et isolation étendues.

### Lot 10 (2026-12-09) : circuit de validation et dépenses hors PIP
- Aucune migration : la table `notifications` existait déjà (migration des échanges), inutilisée jusque-là.
- File « Saisies à valider » (`/validations`, Exécution) pour les titulaires de `depenses.valider` dans leur périmètre de
  directions : valider ou rejeter plusieurs saisies à la fois. Chaque saisie est traitée dans sa propre transaction par
  `DepenseService` (mêmes contrôles qu'une décision isolée : auteur exclu, pièces requises, exercice ouvert) ; les refus
  sont rapportés un à un, une action sans aucun succès est refusée. Les saisies de l'utilisateur sont listées à part.
- Notifications internes (`NotificationsSaisies`, canal base de données) : une saisie qui passe « en attente » prévient les
  validateurs de la direction (hors auteur) ; la décision prévient l'auteur (hors le décideur) avec le motif de rejet.
  Cloche dans l'en-tête, page `/notifications`, marquage comme lues ; chacun ne voit que les siennes.
- Dépenses hors PIP : état « Dépenses par rubrique PIP » (par rubrique, puis hors PIP ; total égal à la situation) ; le filtre
  « PIP » de la situation et des dépenses existait déjà. Le PIP reste indépendant du rattachement au PTBA.
- Tests : `tests/Feature/ValidationTest.php` (7) ; E2E `e2e/13-validations.spec.ts`.

### Lot 11 (2026-12-09) : tableaux de bord
- Plateforme (administrateur général) : `/plateforme/tableau-de-bord` (menu Plateforme) : organisations par statut, demandes à
  traiter, connexions et échecs sur 7 jours, actions de l'administrateur général, exécution consolidée (crédits, engagé,
  décaissé, en attente) et par organisation. Chaque organisation est lue dans son propre contexte (`Tenant::pour`) ; les
  totaux sont sommés et le taux est calculé sur les cumuls (règle 7). Chaque consultation est journalisée
  (`consultation_tableau_plateforme`). Seules les organisations actives ou suspendues sont lues.
- Organisation : carte « En attente de validation » (montant réservé, lien vers son détail) et carte « Écarts physique et
  financier » (activités au-delà du seuil, lien vers l'onglet des écarts) ; graphiques cliquables déjà livrés au lot 7.
- Tests : `tests/Feature/TableauxDeBordTest.php` (4) ; E2E `e2e/14-tableaux-de-bord.spec.ts`.

### Lot 12 (2026-12-09) : rapports Excel et PDF
- Le prompt demandait de soumettre la liste des 15 rapports avant de les écrire ; l'instruction « finis tous les lots » a
  pris le pas : le catalogue (21 rapports) est ci-dessous, à confirmer ou à amender.
- Deux rapports ajoutés : « Dépenses en devises » (par devise : montant saisi, contre-valeur, taux moyen pondéré sur les cumuls)
  et « Saisies en attente de validation » (ancienneté, total réservé égal à la situation). Page « États et exports »
  rangée par thème (`EtatsService::THEMES`) ; un test vérifie que chaque rapport a un thème et un seul.
- Catalogue : Planification (PTBA complet, par direction, par exercice, par composante, budget initial et actualisé,
  programmation financière) ; Financement (financements par source) ; Exécution (engagements, ordonnancements,
  décaissements, non soldés, en attente, paiements par tiers, devises) ; Hors PTBA et PIP (dépenses hors PTBA, par
  rubrique PIP) ; Suivi (financier par ligne, par activité et source, consolidation, physique, écarts physique et financier).
  Plus l'état technique « Détail d'un montant ». Tous : écran, Excel, PDF paysage avec en-tête, logo et pagination,
  mêmes totaux (parcours complet dans `PagesEtIsolationTest`), export journalisé.
- Tests : `tests/Feature/RapportsTest.php` (4).

### Vérification finale des lots 8 à 12
- Vérifié : Pest 177 tests (suite complète : 176 passés et un échec d'un test du lot 11 qui supposait une base de test vide ;
  corrigé, puis relancé seul : 4/4, la suite complète n'a pas été relancée après cette correction) ; Playwright 32/32 en suite
  complète (3 échecs d'un premier passage corrigés : menu « À valider » de l'ancien scénario 01, formulaire long des
  bénéficiaires, page de départ de l'administrateur général).
- Base de travail `gestion_ptba` : migration additive `create_beneficiaires` appliquée ; deux bénéficiaires et la dépense
  DEP-2026-000009 ajoutés à la démonstration sans réinitialisation. Aucune saisie en attente de validation n'a pu être
  ajoutée à la démonstration (un brouillon de circuit existe déjà) : pour l'essayer, publier le brouillon avec une phase
  « validation nécessaire », puis saisir en tant que comptable et valider en tant qu'administrateur.
- Écart de méthode à confirmer : les lots 8 à 12 sont dans un seul commit sur `lots-8-a-12` (leurs fichiers sont imbriqués :
  états, routes, documentation).

**Prochaine action :** retour de l'utilisateur sur les lots 8 à 12 (essais avec les comptes de `docs/COMPTES_DE_TEST.md`).

## État au 2026-11-29
Application recentrée sur le **reporting**. Développée et testée ; **en attente de recette par l'utilisateur**.

Tests : suite Pest (unitaires, fonctionnels, concurrence) et 16 scénarios Playwright (`e2e/`, Chromium).

## Validations
- 2026-11-29 : « je valide » — phase 1 et propositions D1 à D10 acceptées.
- D11 : aucun arrêt demandé ; les phases 2 à 8 ont été enchaînées, en un seul ensemble.
  **Aucune phase 2 à 8 n'est encore validée par l'utilisateur.**

## Demandes et décisions du 2026-11-29 (après la première livraison)
Elles remplacent les points contraires du cahier des charges et de `CONCEPTION.md`.

| Sujet | Décision |
|---|---|
| Port local | 8010 (le port initial était pris) |
| Hiérarchie | PTBA → composantes (sous-composantes) → activités ; plus d'axes, d'objectifs, d'opérations ni de tâches |
| TDR | fiche structurée avec PDF et pièces ; utilisable sans validation ; rattachement d'un engagement facultatif ; barres engagé / mandaté / décaissé |
| Interface | menu horizontal ; formulaire de moins de 5 champs en fenêtre (sauf pages de connexion) ; deux champs par ligne ; en-tête par groupe ; icône sur chaque bouton |
| Validation | **supprimée partout** (application de reporting) : la saisie compte dès l'enregistrement. La règle « nul ne valide ce qu'il a saisi » n'a plus d'objet |
| PTBA | toujours modifiable tant qu'il est en cours ; « budget initial figé » pour la comparaison |
| Saisies | « modifier ou annuler » : jamais effacées |
| Dépassements | bloqués |
| Fonds mobilisés | ne bloquent plus les paiements |
| Budget de composante | activités ≤ composante ; l'enveloppe plafonne aussi ses TDR et marchés |
| « Ajouter une composante » sur une composante | crée une sous-composante |
| Excel | export et import au même format |
| Résultats attendus | liste chiffrée par activité (libellé, unité, cible, réalisé, atteinte) |
| Hors PTBA | « PIP » retiré de la désignation ; l'information PIP reste un filtre |
| Profils | Administrateur (tout, dans son organisation), Directeur (consulte), Comptable (consulte et saisit). Isolation et Super Administrateur conservés |

## Demandes et décisions du 2026-12-07
| Sujet | Décision |
|---|---|
| Données de démonstration | `db:seed` charge `DemoSeeder` si `SEED_DEMO=true` (défaut de `.env.example`), jamais en production |
| Import au format ministère (`ptba.xlsx`) | reconnu automatiquement, en plus du format détaillé |
| Niveau « Résultat » du fichier | ignoré : les activités vont dans la composante (choix de l'utilisateur) |
| Colonnes de financement | reliées à une source existante par code ou libellé ; sinon erreur, pas de création automatique |
| Lignes budgétaires | une par activité, un crédit par source non nulle |
| Indicateurs | un résultat attendu par indicateur ; résultats et acteurs en description ; mois cochés → dates |

## Conséquences à connaître
- Plus de séparation des tâches : une même personne saisit un engagement, son mandat et son paiement.
- La pièce du service fait et la preuve de paiement ne sont plus obligatoires.
- Retirés : circuits de validation, écran « À valider », révisions, écran des rôles, droits limités à une
  direction, notifications.
- Le Comptable n'accède pas au journal d'audit.
- Les anciennes tables des circuits restent en base, inutilisées.

## Vérifications faites
- Plafonds testés au franc près, et sous saisies simultanées réelles (crédits, corrections, double paiement,
  deux TDR sur la même enveloppe, références).
- Toutes les pages parcourues avec les trois profils ; accès croisé entre deux organisations ; règles
  d'interface contrôlées sur le HTML produit.
- Migration de conversion répétée sur une **copie** de la base de travail : montants comptés identiques avant et
  après, aucune ligne orpheline, aucune enveloppe dépassée, 155 pages affichées sans erreur.

## Écarts avec la conception
- `activite_details` fusionnée dans `ptba_element_versions` ; pas de tables `parametres` ni
  `demandes_inscription`.
- Pas de classes Policy : droits par `Gate::before`, middlewares `can:`, contrôles dans les services.
- Repositories limités aux crédits et à la situation ; pas d'Events/Listeners métier.
- Les tables et statuts de versions de PTBA subsistent : « budget actualisé » et « budget initial figé ».

## Limites connues
- Apache et `http://gestion-ptba.test` non configurés ni testés (essais via `artisan serve`) ; Chromium seul.
- Import : ajout seulement ; marchés, programmation mensuelle et dépenses non importés. Format ministère : une
  formule sans valeur enregistrée (fichier non enregistré par un tableur) est signalée, jamais lue comme 0.
- Les graphiques ne sont pas cliquables ; les indicateurs chiffrés le sont.
- Pas de courriels, ni réinitialisation de mot de passe en libre-service, ni QR code TOTP.
- Aucun test de charge ; tableau de bord, arbre du PTBA et listes calculent à la demande.
- Cellules numériques Excel écrites en nombre flottant (calculs faits avant, en décimal).
- Revue de sécurité interne seulement ; pas d'audit externe.

## Remarques
- Cahier des charges : fourni dans le premier message de la première session, pas en fichier.
- La référence `direction_environnement` a été consultée en lecture seule, de même que le dépôt
  `aboubuilding/gesptba` cité en inspiration.

## Guide de l'administrateur (demande du 2026-12-10)
- PDF illustré (14 chapitres, une cinquantaine de captures, annexes règles et dépannage), téléchargeable par l'administrateur
  depuis Administration → Guide de l'administrateur (PDF) ; téléchargement journalisé (`telechargement_guide`).
- Généré par Playwright (`npm run guide:pdf`, `e2e/guide/`) sur les données DÉMO ; le PDF est versionné dans `resources/guides/`.
- À régénérer après toute évolution notable de l'interface. Aucun nouveau paquet.
- Tests : `GuideAdministrateurTest` (téléchargement, accès refusé au directeur et au comptable, journal, menu).

## Import partiel (demandes du 2026-12-10)
- Décision de l'utilisateur, qui remplace « tout ou rien » : les lignes valides sont importées, les invalides listées ;
  les plafonds restent bloquants, élément par élément ; format ministère : « Résultat » = sous-composante.
- Choix pris, à confirmer : responsable inconnu, date ou mois invalide d'une activité = importée « avec réserve » ;
  total ou année du fichier incohérents = simple avertissement ; aucun retrait tant qu'une ligne est rejetée.
- Corrigé au passage : une écriture groupée contrôlait les plafonds avec l'ancien budget total du PTBA.
- Gros fichier touchant un plafond (100 activités) : environ 20 s par étape mesurés en test.

## Guides par profil (demande du 2026-12-11)
- Guides du comptable et du directeur ajoutés, celui de l'administrateur régénéré ; menu « Aide », accès par permission
  (`engagements.saisir`, `audit.consulter`, `organisation.gerer`) ; route `/guides/{profil}`.
- À régénérer après la refonte de la saisie des dépenses.

## Refonte de la saisie des dépenses du PTBA (demande du 2026-12-11, branche `depense-ventilee`)
- Décisions de l'utilisateur : **une dépense ventilée** entre plusieurs sources ; disponible = crédits − **décaissé**
  seulement (l'engagé non décaissé est affiché sans bloquer) ; circuit dessiné avec **OrgChart (jQuery)** partout.
- Assistant en quatre étapes (PTBA et activité, montants par source ; objet et informations facultatives ; première
  phase ; vérification). Plus de saisie PIP : elle suit l'activité ou le projet du PTBA.
- Base : `evenements.source_id`, `groupe`, `rang` (migration additive, source reprise de chaque dépense existante).
  `operations.source_id` n'est plus que la première source : les montants se lisent sur les événements.
- Changement de règle à confirmer : le bénéficiaire devient **facultatif** pour une dépense du PTBA (« Non précisé ») ;
  il reste obligatoire hors PTBA, dont le formulaire est inchangé.
- Paquet `orgchart` 5.0.0, épinglé : dernière version en plugin jQuery (les suivantes ne le sont plus). Sa dépendance
  `jspdf` (export non utilisé) est forcée en 4.x (`overrides`) pour écarter les failles de la 2.x.
