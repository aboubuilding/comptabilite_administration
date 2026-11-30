# Conception (phase 1) — plateforme PTBA et suivi budgétaire

> **Document initial, partiellement remplacé le 2026-11-29** à la demande de l'utilisateur. Ne sont plus
> applicables : workflows et validations (§ 4.8, 6), séparation saisie / validation (§ 9), révisions de PTBA,
> hiérarchie à six niveaux, treize profils, blocage sur les fonds mobilisés et notifications.
> Les règles en vigueur sont dans le [guide utilisateur](GUIDE_UTILISATEUR.md) et les décisions dans
> [SUIVI](SUIVI.md). L'isolation, les montants exacts, les verrous (§ 8) et l'audit restent valables.

Statut : **en attente de validation**. Aucun code ni installation à ce stade.
Les points marqués **(D*n*)** renvoient aux décisions du § 12.

## 1. Stack

| Composant | Choix | Justification |
|---|---|---|
| PHP | 8.3.30 (Laragon) | installé, bcmath et intl présents |
| Framework | Laravel 13.x | version courante, exige PHP ^8.3 (la référence est en 12) |
| Base | MySQL 8.4.3, InnoDB, utf8mb4 | `CHECK`, colonnes générées, verrous de ligne |
| Décimal | `brick/math` (version fixée à l'installation) | arithmétique exacte, arrondi explicite |
| Interface | Blade, Bootstrap 5, JavaScript léger, Vite 7 | vocabulaire proche de la référence, sans SPA |
| Graphiques, icônes, polices | Chart.js, Bootstrap Icons, `@fontsource` (Kumbh Sans, Playfair Display) | servis en local |
| Droits | implémentation interne (rôles, permissions, portée) | portée par direction ou service, isolation maîtrisée |
| Excel | `openspout/openspout` 4.x | la 5.x récente exige PHP 8.4 |
| PDF | `barryvdh/laravel-dompdf` 3.x | repris de la référence |
| Tests | Pest 4 (ou la dernière branche compatible 8.3) | la 5.x exige PHP 8.4 |
| E2E | Playwright 1.65, Chromium | demandé ; structure reprise de la référence |
| Files, cache, sessions | pilote `database` | pas de Redis |

Bases : `gestion_ptba`, `gestion_ptba_test` (Pest, sur MySQL et non SQLite à cause des verrous), `gestion_ptba_e2e`.
Isolation transactionnelle de la connexion : **READ COMMITTED** (voir § 8).

## 2. Architecture

### 2.1 Technique
`Route → Middleware (auth, organisation, permission) → Contrôleur → FormRequest → Service → Repository (interface) → Modèle`

```
app/
  Http/{Controllers,Requests,Middleware}/<Module>
  Services/<Module>            règles métier et transactions
  Repositories/{Interfaces,Eloquent}
  Models, Policies, Enums, Events, Listeners, Jobs, Notifications
  Imports, Exports
  Support/{Argent,Tenancy,Workflow,Audit,Fichiers,References}
```
Les repositories sont réservés aux agrégats métier (PTBA, crédits, engagements, mandats, paiements, indicateurs) et aux référentiels utilisés par les services.

### 2.2 Modules
| Module | Contenu | Phase |
|---|---|---|
| Socle | organisations, comptes, droits, directions, services, exercices, audit, pièces | 2 |
| Financements | bailleurs, sources, mobilisations | 3 |
| PTBA | versions, hiérarchie, lignes, crédits, programmation, indicateurs, réalisations | 3 |
| Workflow | circuits configurables, instances, décisions | 3 |
| Tiers et marchés | fournisseurs, marchés, avenants, factures | 4A |
| Exécution | engagements, mandatements, décaissements | 4A à 4C |
| Hors PTBA et PIP | catégories, lignes hors PTBA, nomenclature PIP | 5 |
| Reporting | indicateurs, tableaux de bord, états | 6 |
| Échanges | import assisté, exports | 7 |
| Finalisation | page publique, notifications, audit complet, sécurité, docs | 8 |

## 3. Menus
Menu latéral déclaré dans `config/menu.php`, filtré par permissions. Une entrée n'apparaît que lorsque son écran fonctionne.
**[R]** = inspiré de la référence.

```
Tableau de bord
PTBA
  Mes PTBA · Activités [R] · Suivi physique · Révisions
Financements
  Bailleurs et partenaires · Sources · Mobilisations
Marchés
  Marchés et bons de commande [R] · Livrables [R] · Factures [R] · Fournisseurs
Exécution
  Engagements [R] · Mandatements [R] · Décaissements [R] · À valider
Hors PTBA
  Dépenses hors PTBA · Lignes et crédits · Catégories · Nomenclature PIP
Reporting
  Situation financière [R] · États · Exports · Import Excel [R]
Audit
  Journal · Parcours d'une dépense
Administration
  Organisation · Directions et services · Exercices · Utilisateurs ·
  Rôles et permissions · Workflows · Paramètres
Plateforme (Super Admin) : Organisations · Demandes · Journal plateforme
```

## 4. Modèle de données

### 4.1 Rationalisation de la liste indicative
| Liste du cahier | Choix |
|---|---|
| axes, objectifs, composantes, activités, opérations, tâches | **un arbre** `ptba_elements` (type) : niveaux configurables sans changer le schéma |
| activités | détails propres dans `activite_details` |
| ptba_financements, activite_financements | les contributions annoncées restent dans `ptba_financements` ; la répartition détaillée est **une seule** table `credits` (ligne × source), les totaux par niveau sont calculés |
| depenses_hors_ptba | un **engagement** avec `rattachement = hors_ptba` : une seule chaîne pour toutes les dépenses |
| utilisateurs | `users` (convention Laravel) |
| historiques, journaux_audit | `journaux_audit` seul ; les décisions sont dans `workflow_validations` |

### 4.2 Versions et identifiants stables
Les engagements doivent survivre aux révisions. L'**identité** d'un élément ou d'une ligne (`ptba_elements`, `lignes_budgetaires`) est stable ; son **contenu** est versionné (`ptba_element_versions`, `credits`). Les réalisations sont rattachées à l'identité.
**Unité élémentaire de crédit : ligne budgétaire × source.** Une ligne est rattachée à une activité ou une opération, ou autorisée directement sur une composante ou le PTBA. Budget du PTBA = somme des crédits. Le coût prévisionnel d'une activité est calculé.

### 4.3 Socle
```mermaid
erDiagram
    organisations ||--o{ users : emploie
    organisations ||--o{ directions : a
    directions ||--o{ services : contient
    organisations ||--o{ exercices_budgetaires : definit
    organisations ||--o{ roles : configure
    roles }o--o{ permissions : accorde
    users ||--o{ affectations_roles : recoit
    roles ||--o{ affectations_roles : concerne
    directions |o--o{ affectations_roles : limite
    services |o--o{ affectations_roles : limite
    organisations ||--o{ pieces_jointes : possede
    organisations |o--o{ journaux_audit : trace
    organisations ||--o{ sequences_references : numerote
    organisations ||--o{ parametres : regle
```

### 4.4 PTBA
```mermaid
erDiagram
    exercices_budgetaires ||--o{ ptbas : couvre
    directions ||--o{ ptbas : elabore
    ptbas ||--o{ ptba_versions : versionne
    ptbas ||--o{ ptba_elements : identifie
    ptba_versions ||--o{ ptba_element_versions : decrit
    ptba_elements ||--o{ ptba_element_versions : "contenu par version"
    ptba_element_versions ||--o| activite_details : precise
    ptba_elements ||--o{ lignes_budgetaires : porte
    ptba_elements ||--o{ indicateurs : mesure
    ptba_versions ||--o{ indicateur_cibles : fixe
    indicateurs ||--o{ indicateur_cibles : a
    ptba_versions ||--o{ programmations : planifie
    ptba_elements ||--o{ programmations : concerne
    ptba_elements ||--o{ realisations : execute
```

### 4.5 Financements
```mermaid
erDiagram
    bailleurs |o--o{ sources_financement : alimente
    ptba_versions ||--o{ ptba_financements : annonce
    sources_financement ||--o{ ptba_financements : contribue
    ptba_versions ||--o{ credits : ouvre
    lignes_budgetaires ||--o{ credits : recoit
    sources_financement ||--o{ credits : finance
    lignes_budgetaires ||--o{ positions_credit : "verrou"
    sources_financement ||--o{ positions_credit : "verrou"
    sources_financement ||--o{ mobilisations : verse
    ptbas |o--o{ mobilisations : destine
    exercices_budgetaires ||--o{ mobilisations : rattache
```

### 4.6 Marchés et tiers
```mermaid
erDiagram
    fournisseurs ||--o{ comptes_fournisseur : detient
    fournisseurs ||--o{ marches : titulaire
    lignes_budgetaires |o--o{ marches : impute
    marches ||--o{ avenants : modifie
    marches ||--o{ marche_etapes : franchit
    marches ||--o{ livrables : attend
    marches ||--o{ factures : recoit
    marches |o--o{ engagements : "couvre"
```

### 4.7 Exécution, hors PTBA, PIP
```mermaid
erDiagram
    positions_credit ||--o{ engagements : consomme
    fournisseurs |o--o{ engagements : beneficie
    categories_depenses |o--o{ engagements : classe
    rubriques_pip |o--o{ engagements : inscrit
    engagements ||--o{ degagements : reduit
    engagements ||--o{ mandatements : liquide
    factures |o--o{ mandatements : justifie
    mandatements ||--o{ decaissements : paie
    comptes_tresorerie ||--o{ decaissements : debite
```

### 4.8 Workflow
```mermaid
erDiagram
    workflows ||--o{ workflow_etapes : definit
    workflows ||--o{ workflow_instances : modele
    workflow_instances ||--o{ workflow_instance_etapes : "copie figée"
    workflow_instance_etapes ||--o{ workflow_validations : trace
```

## 5. Migrations prévues

Règles communes : `organisation_id` non nul + clé étrangère sur toute table métier ; `UNIQUE(organisation_id, id)` sur les parents et **clés étrangères composées** sur les tables financières, pour qu'aucune ligne ne référence une autre organisation ; montants `DECIMAL(18,2)` avec `CHECK` positif ; statuts en `VARCHAR` adossés à des enums PHP ; `restrictOnDelete`.

| Ph. | Table | Colonnes clés | Contraintes et index |
|---|---|---|---|
| 2 | organisations | nom, sigle, logo, statut, admin_principal_id | unique sigle ; index statut |
| 2 | users | organisation_id (nul pour Super Admin), email, est_super_admin, actif | unique email ; `CHECK` super admin ⇔ sans organisation |
| 2 | directions, services | code, libellé, direction_id, actif | unique (org, code) |
| 2 | roles, permissions, role_permission, affectations_roles | code ; affectation : direction_id, service_id nuls | unique (org, code) ; unique (user, rôle, portée) |
| 2 | exercices_budgetaires | annee, date_debut, date_fin, statut | unique (org, annee) ; fin > début |
| 2 | pieces_jointes | morph, chemin, nom_original, mime, taille, empreinte | index (org, morph) |
| 2 | journaux_audit | user_id, action, objet, avant, apres (JSON), motif, ip, created_at | **déclencheurs refusant UPDATE et DELETE** ; index (org, objet), (org, date) |
| 2 | sequences_references, parametres | type, exercice, dernier_numero | unique (org, type, exercice) |
| 3 | bailleurs, sources_financement | sigle, type, bailleur_id, controle_mobilisation | unique (org, code) |
| 3 | niveaux_hierarchie | type, libellé, actif, obligatoire, ordre | unique (org, type) |
| 3 | ptbas | exercice_id, direction_id, responsable_id, code, période, statut, version_en_vigueur_id, financement_partiel_autorise | unique (org, code) ; index (org, exercice, direction) |
| 3 | ptba_versions | numero, type (initiale, révision, activité supplémentaire), statut, motif, saisi_par | unique (ptba, numero) ; colonne générée : une seule version ouverte |
| 3 | ptba_elements / ptba_element_versions | type / version, parent, code, libellé, ordre | unique (version, code), (version, element) |
| 3 | activite_details | résultat, situation de référence, unité, dates, responsable, statut d'exécution, inscrit_pip, rubrique_pip_id | 1-1 avec l'élément versionné |
| 3 | lignes_budgetaires | ptba_id nul, exercice_id, element_id, code, libellé | unique (org, exercice, ptba, code) |
| 3 | ptba_financements, credits | version, source, montant | unique (version, source), (version, ligne, source) |
| 3 | positions_credit | ligne, source | unique (ligne, source) : ancre de verrouillage, **sans montant stocké** |
| 3 | indicateurs, indicateur_cibles, programmations, realisations | unité, poids, cible ; periode_type, periode ; quantité, date effective | unique (version, element, période) |
| 3 | mobilisations | source, exercice, ptba nul, date, montant, statut | index (org, exercice, source, ptba) |
| 3 | workflows, workflow_etapes, workflow_instances, workflow_instance_etapes, workflow_validations | type_document, ordre, permission, seuil_min | unique (instance, ordre) ; index en attente |
| 4A | fournisseurs, comptes_fournisseur | code, raison sociale, IFU ; coordonnées **chiffrées** | unique (org, code), (org, IFU) |
| 4A | marches, avenants, marche_etapes, livrables, factures | référence, type, mode de passation, fournisseur, ligne, montant | unique (org, référence), (marché, n° facture) |
| 4A | engagements, degagements | référence, rattachement, position_credit_id, ptba_id, montant, date, objet, fournisseur ou bénéficiaire, direction_id, categorie_id, inscrit_pip, rubrique_pip_id, marche_id, statut, saisi_par, soumis_par, jeton | unique (org, référence), (org, jeton) ; `CHECK` cohérence rattachement ; index (org, position, statut), (org, ptba, statut) |
| 4B | mandatements | engagement, montant, date, service fait (date, attestant, pièce), facture_id, statut | unique (org, référence) ; index (engagement, statut) |
| 4C | comptes_tresorerie, decaissements | mandat, montant, mode, compte, reference_transaction, statut, confirme_par | unique (org, référence) ; colonne générée : unique (org, compte, transaction) hors rejetés et annulés |
| 5 | categories_depenses, rubriques_pip | code, libellé, actif | unique (org, code) |
| 7 | imports, import_lignes | fichier, correspondance, statut, erreurs | zone d'attente séparée du métier |
| 8 | notifications, demandes_inscription, acces_assistance | standard Laravel | — |

La source d'un mandat ou d'un paiement n'est **pas** recopiée : elle se lit via l'engagement (héritage garanti).

## 6. États et workflows

### 6.1 PTBA
```mermaid
stateDiagram-v2
    [*] --> Brouillon
    Brouillon --> EnElaboration: premier élément saisi
    EnElaboration --> Soumis: soumettre (contrôles de cohérence OK)
    Soumis --> EnElaboration: retirer
    Soumis --> Rejete: rejet motivé
    Rejete --> EnElaboration: corriger
    Soumis --> Valide: dernière étape approuvée
    Valide --> EnExecution: mise en exécution ou premier engagement soumis
    EnExecution --> Cloture: clôture
    Valide --> Cloture: clôture motivée
    Cloture --> Archive
```

### 6.2 Version (révision et activité supplémentaire)
```mermaid
stateDiagram-v2
    [*] --> Preparation: copie de la version en vigueur
    Preparation --> Soumise
    Soumise --> Rejetee: motif
    Rejetee --> Preparation
    Soumise --> EnVigueur: validée, planchers revérifiés sous verrou
    EnVigueur --> Remplacee: version suivante validée
    Preparation --> Abandonnee: motif
```
La version en vigueur reste applicable jusqu'à la validation. Une seule révision ouverte par PTBA.

### 6.3 Engagement et mandat
```mermaid
stateDiagram-v2
    [*] --> Brouillon
    Brouillon --> Soumis: contrôle du plafond, réservation
    Soumis --> EnAttente: étape intermédiaire approuvée
    Soumis --> Valide: étape unique approuvée
    EnAttente --> Valide: dernière étape, plafond revérifié
    Soumis --> Rejete: motif, réservation libérée
    EnAttente --> Rejete: motif, réservation libérée
    Rejete --> Brouillon: correction
    Brouillon --> Annule
    Rejete --> Annule: motif
    Soumis --> Annule: motif
    EnAttente --> Annule: motif
    Valide --> Annule: motif, aucune opération active en aval
```
Un rejet à une étape intermédiaire renvoie par défaut au saisisseur ; une étape peut être configurée pour renvoyer à l'étape précédente.
Seul un brouillon jamais soumis peut être supprimé.

### 6.4 Décaissement
```mermaid
stateDiagram-v2
    [*] --> Brouillon
    Brouillon --> Soumis: reliquat réservé, fonds mobilisés vérifiés
    Soumis --> EnAttente: étape intermédiaire
    Soumis --> Valide: paiement autorisé
    EnAttente --> Valide: dernière étape
    Soumis --> Rejete: motif
    EnAttente --> Rejete: motif
    Rejete --> Brouillon
    Valide --> Confirme: preuve de paiement, autre utilisateur que le saisisseur
    Valide --> Annule: motif
    Confirme --> Annule: permission dédiée, motif, autre que le confirmateur
```

### 6.5 Moteur de workflow
- Un circuit par type de document : PTBA, révision, engagement, dégagement, mandat, décaissement, mobilisation.
- Étape : libellé, ordre, **permission** requise, portée (organisation ou direction), seuil de montant facultatif.
- À la soumission, les étapes applicables sont **copiées** dans l'instance : modifier le circuit ne touche pas les dossiers en cours.
- Chaque étape trace : intervenant, date de soumission et de traitement, décision, commentaire, pièces.
- Sans configuration, un circuit par défaut à une étape est créé.

## 7. Formules

Σ porte sur le décimal exact. *Actif* = Soumis, En attente, Validé.

| Grandeur | Formule |
|---|---|
| Crédit en vigueur (ligne, source) | `credits.montant` de la version en vigueur |
| Engagement net | montant − Σ dégagements validés |
| **Disponible à engager** | crédit − Σ engagements nets **actifs** (les soumis réservent : votre réponse) |
| Reste à mandater | engagement net validé − Σ mandats actifs |
| Reste à payer | mandat validé − Σ décaissements Confirmés − Σ décaissements en cours (Soumis, En attente, Validé) |
| Fonds mobilisés disponibles (source, PTBA ou exercice hors PTBA) | Σ mobilisations validées − Σ décaissements en cours et confirmés |
| Budget de référence B | somme des crédits de la version en vigueur, filtrée comme l'indicateur |
| Taux d'engagement | Σ engagé net validé / B × 100 |
| Taux de mandatement | Σ mandats validés / B × 100 |
| Taux de décaissement | Σ confirmé / B × 100 |
| Mandaté / engagé, décaissé / mandaté | rapports des cumuls |
| **Taux de consommation des crédits** (D1) | Σ engagements nets actifs (validés **et réservés**) / B × 100 |
| Solde disponible | B − Σ engagements nets actifs |
| Contribution d'une source | montant de la source / budget total × 100 |
| À rechercher | budget total − Σ financements (PTBA à financement partiel) |

Dénominateur nul : « — ». Calcul avec échelle interne élevée, arrondi demi-supérieur à 2 décimales à l'affichage seulement. FCFA uniquement.

**Taux physique** (D5) : indicateur = min(réalisé cumulé / cible, 100 %) ; les quantités réalisées sont des incréments au-delà de la situation de référence. Activité = moyenne des indicateurs pondérée par leur poids (1 par défaut). Niveaux supérieurs = moyenne pondérée par le **coût** des activités ; poids égaux si tous les coûts sont nuls. Les activités sans cible sont exclues et signalées. En retard : date de fin dépassée et taux < 100 %.

**Cohérence exigée à la soumission d'un PTBA** : codes uniques ; niveaux obligatoires présents ; au moins une activité ; chaque activité a responsable, période dans l'exercice, et au moins une ligne ou la mention « sans coût » ; Σ crédits par source = contribution annoncée dans `ptba_financements` ; Σ contributions = budget total (ou inférieure si le financement partiel est autorisé, écart affiché) ; programmation ≤ cible.
Le budget total est le champ `budget_total` de la version ; il doit égaler Σ des coûts des lignes. En financement partiel, chaque ligne porte un coût prévu, ses crédits financés pouvant être inférieurs ; **seuls les crédits financés sont engageables**.

## 8. Accès concurrents

1. Toute écriture financière passe par un service, dans `DB::transaction(..., 3)` (reprise sur interblocage).
2. Verrous `lockForUpdate`, toujours dans cet ordre : PTBA → `positions_credit` (id croissant) → mobilisation (ligne `sources_financement`) → marché → engagement → mandat → décaissement.
3. **READ COMMITTED** : les sommes lues après le verrou voient les transactions déjà validées. En REPEATABLE READ, un instantané pris avant le verrou pourrait être périmé.
4. Plafonds et statut relus **après** verrou, à la soumission et à la validation.
5. Aucun total stocké : les sommes sont calculées depuis les opérations. Optimisation éventuelle en phase 8, avec contrôle de rapprochement.
6. Contrôle à **tous les niveaux** (votre réponse) : ligne × source, puis opération, activité, composante, PTBA et source. Les crédits des niveaux étant des sommes de lignes, le contrôle élémentaire les garantit ; ils sont néanmoins revérifiés, notamment à la validation d'une révision (plancher = engagements actifs).
7. Plafond marché : Σ engagements actifs liés ≤ marché + avenants, marché verrouillé.
8. Références : ligne de `sequences_references` verrouillée, format `ENG-2026-000001`.
9. Double soumission : jeton d'idempotence unique par formulaire, bouton verrouillé, transition conditionnée au statut relu.
10. Tests de concurrence réels : processus PHP parallèles sur MySQL.

## 9. Droits et séparation des tâches

Permissions au format `module.action` (exemples : `ptba.creer`, `ptba.soumettre`, `ptba.valider`, `engagements.saisir`, `engagements.valider`, `engagements.annuler`, `decaissements.confirmer`, `fournisseurs.coordonnees_bancaires`, `audit.consulter`). Une affectation peut être limitée à une direction ou un service.

S = saisir et soumettre · V = valider · C = consulter · G = gérer · — = aucun. Matrice **de départ**, modifiable.

| Profil | Admin | PTBA | Suivi physique | Financements | Marchés | Engagement | Mandat | Décaissement | Audit |
|---|---|---|---|---|---|---|---|---|---|
| Administrateur de l'organisation | G | C | C | G (référentiels) | C | C | C | C | C |
| Responsable de direction | — | S, V (circuit) | V | C | C | V | C | C | — |
| Responsable de service | — | S | S | C | C | S | C | C | — |
| Responsable PTBA | — | S, G | G | S | C | C | C | C | — |
| Agent de planification | — | S | S | C | C | C | — | — | — |
| Responsable financier | — | C, V | C | G, V | C | V | V | V | C |
| Responsable de l'engagement | — | C | — | C | S | S, V | C | C | — |
| Responsable du mandatement | — | C | — | C | C | C | S, V | C | — |
| Responsable du décaissement | — | C | — | C | C | C | C | S, confirmer | — |
| Contrôleur | — | C, V | C | C | C | V | V | V | C |
| Directeur | — | V | C | C | C | V | C | C | — |
| Ordonnateur | — | V | C | C | V | V | V | V | — |
| Auditeur | — | C | C | C | C | C | C | C | C |

L'administrateur ne saisit ni ne valide d'opération financière par défaut.

Séparation des tâches, vérifiée dans les services (aucune permission ne la contourne) :
- ni le saisisseur ni le soumetteur ne valide ;
- un même utilisateur ne valide pas deux étapes d'un même dossier (D6) ;
- le saisisseur d'un paiement ne le confirme pas ;
- le confirmateur d'un paiement ne l'annule pas.

## 10. Isolation multi-organisation

- Un utilisateur appartient à une seule organisation.
- Contexte `Tenant` fixé par middleware ; trait `AppartientOrganisation` : portée globale + remplissage automatique ; `organisation_id` n'est jamais accepté depuis une requête.
- **Fermé par défaut** : sans contexte, une requête ne retourne rien ; le contournement est explicite et réservé à la plateforme.
- Liaison de route filtrée : l'objet d'une autre organisation donne 404.
- Validation : règles `exists` et `unique` limitées à l'organisation.
- Policies en seconde barrière ; clés étrangères composées en troisième.
- Fichiers sous `organisations/{id}/` sur disque privé ; jobs et notifications portent l'organisation et rétablissent le contexte ; clés de cache préfixées.
- Requêtes d'agrégation : uniquement via les repositories, avec le filtre d'organisation testé.
- Super Admin : statuts et comptes des organisations seulement. Accès aux données uniquement par une **assistance accordée par l'organisation**, temporaire, en lecture seule et journalisée (D7).
- Chaque module a son test d'accès croisé (liste, fiche, modification, fichier, export).

Sécurité : limitation des tentatives, mots de passe robustes, sessions régénérées, CSRF, en-têtes de sécurité, pièces contrôlées (extension **et** type réel, taille), secrets et coordonnées bancaires masqués dans l'audit. Double authentification TOTP pour les validateurs : phase 8.

## 11. Tests et critères d'acceptation

Niveaux : unitaires (décimal, taux, transitions) ; fonctionnels Pest sur MySQL (services, droits, isolation) ; concurrence (processus parallèles) ; E2E Playwright (un parcours par profil, base `gestion_ptba_e2e`, sessions mémorisées).

**Données de test** : `ReferentielSeeder` (permissions, profils, sans donnée fictive) ; `DemoSeeder` séparé, libellé **« DÉMO »**, refusé en production, couvrant deux organisations et presque toutes les entités à tous les statuts. Il passe par les services pour respecter les règles. Comptes de test remis avec la documentation finale ; le mot de passe de démonstration ne sert jamais en production.

| Phase | Critères d'acceptation |
|---|---|
| 2 | A et B invisibles l'une pour l'autre, URL forgée → 404, fichier compris ; menu selon droits ; actions tracées ; audit non modifiable même en SQL applicatif |
| 3 | PTBA incohérent non validable (un test par règle) ; PTBA validé modifiable par révision seulement ; exemple 100 000 000 = 40 + 35 + 15 + 10 millions : 40 %, 35 %, 15 %, 10 % ; 99 999 999 refusé ; auto-validation refusée ; circuit en cours inchangé après modification |
| 4A | dépassement refusé, y compris 2 soumissions simultanées de 60 sur un disponible de 100 : une seule passe ; plafond marché |
| 4B | Σ mandats actifs ≤ engagement ; service fait obligatoire ; annulation d'un engagement mandaté refusée |
| 4C | double paiement impossible (double clic, concurrence, référence de transaction) ; fonds non mobilisés → refus ; parcours complet reconstitué |
| 5 | les taux des PTBA sont identiques avant et après une dépense hors PTBA ; filtres PTBA et PIP indépendants (4 combinaisons) |
| 6 | chaque total = somme de son détail ; mêmes filtres sur indicateur et détail ; dénominateur nul → « — » |
| 7 | fichier erroné : 0 écriture métier ; import transactionnel ; totaux exportés = écran |
| 8 | toute la suite passe ; installation reproduite depuis la documentation |

## 12. Contradictions, manques et décisions

### 12.1 Réponses déjà données (intégrées)
| Point | Réponse retenue |
|---|---|
| Engagement soumis | réserve les crédits |
| Source par engagement | une seule |
| Paiement sans fonds mobilisés | bloqué |
| Niveau de contrôle des crédits | tous les niveaux (§ 8.6) |
| Engagements non soldés à la clôture | aucun traitement : liste « non soldés » seulement ; pas de report ni d'annulation |
| Autres devises | aucune |
| Réglementation et circuit réel | aucun imposé : modes de passation et circuits paramétrables, sans contrôle réglementaire automatique |

### 12.2 Contradictions relevées
1. § 6.5 calcule le disponible sur les seuls engagements **validés**, mais vous confirmez que les soumis réservent : la formule du § 7 prévaut.
2. Taux de consommation : vous avez répondu « ok » sans définition au cahier ; ma proposition est en D1.
3. « Somme des financements = budget total » : le budget doit être défini indépendamment des financements, sinon la règle est vide → coût des lignes (§ 7).
4. Blocage des paiements sans mobilisation : le cahier ne dit rien du hors PTBA ni de l'État (D2).
5. « Soumis » et « En attente de validation » sont redondants : Soumis = aucune étape traitée ; En attente = au moins une étape approuvée.
6. Le cahier ne prévoit aucun moyen de libérer le reliquat d'un engagement partiellement mandaté (D3).
7. Les dépenses hors PTBA doivent subir « les mêmes contrôles », mais aucun crédit n'est défini pour elles (D4).
8. Le dossier prévu `gestion-ptba` n'existe pas ; le dossier ouvert est `comptabilite_administration`, et il était vide (D8).

### 12.3 Périmètre « Marchés » proposé (D9)
Marché, contrat ou bon de commande : référence, objet, type, mode de passation (liste paramétrable), fournisseur, ligne ou activité, montant, dates, statut (En préparation, Attribué, En exécution, Soldé, Résilié, Annulé), pièces ; étapes de passation datées et ordonnées ; avenants ; livrables avec réception (justifiant le service fait) ; factures ; liens vers engagements, mandats et paiements. **Exclus** : TDR, appels d'offres en ligne, dépouillement, notation des soumissionnaires.

## Résumé

Application Laravel 13 / MySQL 8.4, multi-organisation et fermée par défaut. Le PTBA est un arbre versionné ; le crédit élémentaire est **ligne × source** ; une **seule chaîne** engagement → mandat → paiement sert les dépenses PTBA et hors PTBA ; les plafonds sont calculés sous verrou en READ COMMITTED ; les circuits de validation sont figés à la soumission ; l'audit est protégé en base.

## Décisions à prendre

| N° | Question | Proposition par défaut | Effet |
|---|---|---|---|
| D1 | Définition du taux de consommation des crédits ? | (engagé validé + réservé) / budget | mesure les crédits devenus indisponibles ; distinct du taux d'engagement |
| D2 | Le blocage « fonds non mobilisés » vise-t-il l'État et le hors PTBA ? | oui pour toutes les sources, désactivable source par source ; hors PTBA : mobilisation par exercice et source | sans mobilisation saisie, aucun paiement |
| D3 | Autoriser le dégagement partiel d'un engagement ? | oui, motivé, validé par une autre personne, jamais sous le mandaté | évite des crédits bloqués |
| D4 | Les dépenses hors PTBA ont-elles des crédits plafonnés ? | oui : lignes hors PTBA par exercice, avec crédits par source, validés | mêmes contrôles que le PTBA ; il faut les saisir avant d'engager |
| D5 | Pondération du taux physique ? | par coût des activités (§ 7) | les grosses activités pèsent davantage |
| D6 | Un utilisateur peut-il valider deux étapes d'un même dossier ? | non | il faut au moins un validateur par étape |
| D7 | Accès du Super Admin aux données d'une organisation ? | sur autorisation de l'organisation, temporaire, lecture seule (phase 8) | aucun accès avant la phase 8 |
| D8 | Dossier et URL ? | garder `comptabilite_administration`, URL `http://gestion-ptba.test` par hôte virtuel Laragon | un « _ » dans un nom d'hôte est à éviter |
| D9 | Périmètre Marchés du § 12.3 ? | validé tel quel | TDR écartés |
| D10 | Laravel 13 plutôt que 12 (référence) ? | 13 | version courante ; code de référence adapté |
| D11 | Enchaîner les phases 2 à 8 sans arrêt intermédiaire ? | au choix : votre demande finale (application, E2E, données, documentation, comptes) le suggère, le cadre demande un arrêt par phase | détermine le rythme ; chaque phase reste testée et consignée |
