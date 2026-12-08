# Suivi du projet

## Refonte demandée le 2026-12-08 (circuits, événements, projets PIP)
Source : prompt de l'utilisateur du 2026-12-08 (rôle, contraintes, 18 règles métier, lots 0 à 12).
Il l'emporte sur le cahier des charges. **Phase 0 faite et tranchée : [audit.md](audit.md).** Lot 2 livré, en attente de validation.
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
| 2 | Exercices et projets PIP | livré le 2026-12-08, à valider ; branche `lot-2-projets` |
| 3 | PTBA, sources de financement, programmation mensuelle | à faire |
| 4 | Import Excel (réimport sans doublons), export Excel et PDF | à faire |
| 5 | Circuits paramétrables et versionnés | à faire |
| 6 | Événements d'exécution, pièces, annulations | à faire |
| 7 | Suivi par activité et source, consolidation, détail au clic | à faire |
| 8 | Suivi physique | à faire |
| 9 | Fournisseurs et bénéficiaires | à faire |
| 10 | Dépenses hors PIP et circuit de validation | à faire |
| 11 | Tableaux de bord organisation et administrateur | à faire |
| 12 | Rapports Excel et PDF (15) | à faire |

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

**Prochaine action :** validation du lot 2 par l'utilisateur, puis plan du lot 3.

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
