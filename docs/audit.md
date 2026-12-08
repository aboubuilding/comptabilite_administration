# Audit et conception de la refonte (phase 0)

Date : 2026-12-08. Aucune ligne de code modifiée pour cet audit.
Base auditée : `main` au commit `686c7e6`.

## 0. Sources

| Source demandée | Constat |
|---|---|
| `docs/cahier-des-charges.md` | **Absent.** Le cahier des charges initial n'existe que sous forme de synthèse dans `docs/CONCEPTION.md`, et `docs/SUIVI.md` a modifié une partie de son contenu. Je n'en ai rien reconstitué. La liste des « 15 rapports » ne peut pas être vérifiée. |
| `docs/ptba.xlsx` | Absent de `docs/`. Le fichier est **à la racine** (`ptba.xlsx`, versionné). Il est analysé au §3. |
| `../direction_environnement` | Présent. Consulté en lecture seule, à travers la synthèse déjà faite (`docs/ANALYSE_REFERENCE.md`, §3 à §6 : menu « Projets & Marchés »). Rien n'a été modifié ni exécuté. |

## 1. Environnement et code existant

| Élément | Relevé |
|---|---|
| PHP / Laravel | PHP 8.3.30 (Laragon), Laravel 13.44.1 |
| Base | MySQL 8.4.3. Bases : `gestion_ptba` (travail), `gestion_ptba_test`, `gestion_ptba_e2e` |
| Interface | Blade, Bootstrap 5.3, Bootstrap Icons, Chart.js, Vite, tout servi en local. **Ni jQuery ni AJAX** : formulaires POST classiques, 87 lignes de JS natif (`resources/js/app.js`) |
| Paquets PHP | `openspout/openspout` (Excel), `barryvdh/laravel-dompdf` (PDF), `brick/math` (calcul décimal exact) |
| Architecture | 24 contrôleurs ; services dans `app/Services/{Execution,Ptba,Reporting}` ; 2 repositories (crédits, situation) ; 9 FormRequests ; **32 appels `validate()` directement dans des contrôleurs** ; **aucune classe Policy** (droits par `Gate::before`, middleware `can:` et contrôles dans les services) |
| Droits | `config/droits.php` : 33 permissions « module.action », 3 profils (Administrateur, Directeur, Comptable). Plus un Super Administrateur de plateforme, qui n'accède aux données d'une organisation que par un « accès d'assistance » limité dans le temps |
| Isolation | Portée globale `AppartientOrganisation` (`whereRaw('1 = 0')` sans contexte), `organisation_id` imposé à la création, immuable ensuite. Les requêtes SQL brutes des repositories filtrent explicitement par `Tenant::exiger()`. Clés étrangères composites `(organisation_id, id)` sur la chaîne de la dépense |
| Montants | `DECIMAL(18,2)` partout ; calculs avec `App\Support\Argent` (BigDecimal) |
| Concurrence | `lockForUpdate` sur des ancres (`positions_credit`), jeton anti double envoi (`jeton` unique), tests de concurrence réels (`tests/Concurrence`) |
| Audit | `journaux_audit` : organisation, utilisateur, action, objet, avant/après (JSON), motif, IP, date. Ajout seul, garanti par un déclencheur MySQL |
| Tests | Pest 4 : 94 tests (8 fichiers Feature, 1 Unit, concurrence). Playwright : 4 fichiers, 16 scénarios. Dernière suite complète : 92/94 le 2026-12-07 ; les 2 échecs (test du seeder) ont été corrigés et ce fichier repasse. **La suite complète n'a pas été relancée depuis** |
| Données de travail | Données de démonstration uniquement : 3 organisations, 5 PTBA, 14 lignes, 13 engagements, 7 mandats, 8 paiements, aucun compte réel |

### Tables actuelles (62)
Socle : `organisations`, `users`, `directions`, `services`, `roles`, `role_permission`, `affectations_roles`,
`exercices_budgetaires`, `pieces_jointes`, `journaux_audit`, `sequences_references`, `acces_assistance`, `notifications`.
PTBA : `ptbas`, `ptba_versions`, `ptba_elements`, `ptba_element_versions`, `niveaux_hierarchie`, `lignes_budgetaires`,
`ligne_couts`, `ptba_financements`, `credits`, `positions_credit`, `indicateurs`, `indicateur_cibles`, `programmations`,
`realisations`, `bailleurs`, `sources_financement`, `categories_depenses`, `rubriques_pip`, `mobilisations`, `tdrs`.
Exécution : `engagements`, `degagements`, `mandatements`, `decaissements`, `comptes_tresorerie`, `fournisseurs`,
`marches`, `avenants`, `marche_etapes`, `livrables`, `factures`.
Échanges : `imports`, `import_lignes`.
Héritées et **inutilisées** depuis le 2026-11-29 : `workflows`, `workflow_etapes`, `workflow_instances`,
`workflow_instance_etapes`, `workflow_validations` (0 ligne).

## 2. Demandé / existant

État : **E** existant, **P** partiel, **A** absent, **C** existant mais contraire à la demande (une décision validée devrait changer).

| # | Fonctionnalité demandée | État | Constat | Fichiers concernés |
|---|---|---|---|---|
| 1 | Isolation par organisation (y compris exports, téléchargements) | E | Portée globale, policies de fait dans les services, test d'accès croisé par module | `app/Support/Tenancy/*`, `Http/Middleware/ContexteOrganisation.php`, `tests/Feature/PagesEtIsolationTest.php` |
| 2 | L'administrateur général voit tout | **C** | Le Super Administrateur ne voit rien sans accès d'assistance accordé par l'organisation (choix de sécurité validé) | `PlateformeController`, `AccesAssistance` |
| 3 | Policies, FormRequests | P | Aucune Policy ; 9 FormRequests, 32 validations directement dans les contrôleurs | `app/Http/Controllers/*`, `app/Http/Requests/*` |
| 4 | Journal d'audit complet | E | Tous les champs demandés présents, ajout seul | `app/Support/Audit/*` |
| 5 | Exercices budgétaires | E | | `exercices_budgetaires`, `ReferentielController` |
| 6 | Projets PIP | **A** | Seulement une nomenclature `rubriques_pip` et un booléen `inscrit_pip`. Pas de table projets | — |
| 7 | PTBA : statut brouillon / validé / clôturé | **C** | Statuts `en_execution`, `cloture`, `archive`. PTBA « toujours modifiable tant qu'il est en cours » (décision du 2026-11-29) | `app/Enums/StatutPtba.php`, `Services/Ptba/PtbaService.php` |
| 8 | Hiérarchie PTBA → Composantes → Résultats → Activités | **C** | Composantes (avec sous-composantes) → Activités. Le niveau Résultat a été retiré le 2026-11-29, et ignoré à l'import le 2026-12-07 à ta demande | `app/Enums/TypeElement.php`, `ptba_elements`, `Imports/FormatMinistere.php` |
| 9 | Financement par source ≤ budget, « reste à financer » | P | Contrôlé au niveau de la **ligne budgétaire** (crédits par source ≤ coût prévu), pas de l'activité ; pas d'affichage « reste à financer » | `StructurePtbaService`, `credits`, `ligne_couts` |
| 10 | Programmation mensuelle | P | Physique uniquement (quantité par indicateur et par mois), pas financière | `programmations`, `SuiviPhysiqueService` |
| 11 | Révision et virement de crédits historisés, plancher = consommé | P | Versions de PTBA et « budget initial figé » ; un crédit ne peut pas passer sous l'engagé. Pas d'objet « virement » | `ptba_versions`, `StructurePtbaService::ecrire` |
| 12 | Import Excel (prévisualisation, contrôles, rapport) | E | Formats détaillé et ministère, tout ou rien, numéros de ligne Excel | `app/Imports/*`, `ImportController` |
| 13 | Réimport sans doublons | P | Les doublons sont **refusés** ; pas de mise à jour d'un import précédent | `ImportPtbaService` |
| 14 | Export Excel / PDF | E | Export Excel du PTBA ; 13 états en Excel et PDF | `ModelePtbaExcel`, `Services/Reporting/EtatsService.php` |
| 15 | Circuit paramétrable et versionné | **A** | Chaîne figée Engagement → Mandatement → Décaissement, dans 3 tables | `Services/Execution/*` |
| 16 | Type de phase normalisé, exactement une phase `decaissement` | **A** | | — |
| 17 | Événements génériques (aucune colonne de total) | P | Déjà **aucune colonne de cumul** : les totaux sont calculés à partir des opérations. Mais il y a une table par phase, pas une table d'événements | `Repositories/Eloquent/SituationRepository.php`, `CreditRepository.php` |
| 18 | Disponible par activité **et** source | P | Contrôlé par **ligne × source** (une activité peut avoir plusieurs lignes) | `ControleCredits`, `positions_credit` |
| 19 | Événements en attente qui réservent ; seuls les validés comptent | **C** | Validation supprimée partout le 2026-11-29 : une saisie compte dès son enregistrement | `migrations/2026_11_29_200000_supprimer_la_validation.php` |
| 20 | Verrous, anti double envoi | E | | `tests/Concurrence` |
| 21 | Aucune suppression ; annulation ou rectification par un nouvel événement ; refus d'une annulation incohérente | P | Pas de suppression (déclencheurs), annulation motivée, refus si une phase suivante existe. Mais les **corrections modifient la saisie** (tracée au journal) au lieu de créer un événement | `SaisieOperationService::corriger`, `*Service::modifier` |
| 22 | Situation à une date (date réelle ; une annulation compte à sa propre date) | P | Dates réelles stockées (`date_engagement`…) ; une annulation retire l'opération **rétroactivement** (statut), elle ne prend pas effet à `annule_le` | `SituationRepository` |
| 23 | Taux et soldes définis par le prompt | P | Taux sur crédits cumulés (règle respectée) ; soldes définis pour Engagement → Mandat → Paiement | `IndicateursService` |
| 24 | Devises, taux, contre-valeur XOF | **A** | Tout en FCFA | — |
| 25 | PIP / hors PIP / « PTBA hors projet » | P | Lignes « hors PTBA » et filtre PIP ; pas de projets, donc pas de ligne « PTBA hors projet » | `LigneHorsService`, `rubriques_pip` |
| 26 | Séparation des tâches (paramétrable) | **C** | Retirée le 2026-11-29 avec la validation | — |
| 27 | Pièces justificatives | E | Stockage privé, téléchargement contrôlé (`peutConsulter`) | `PieceJointeService`, `PieceJointeController` |
| 28 | Suivi physique | E | Indicateurs, cibles, programmation mensuelle, réalisations annulables | `SuiviPhysiqueService` |
| 29 | Fournisseurs et bénéficiaires | P | Fournisseurs (coordonnées bancaires chiffrées, accès journalisé) ; bénéficiaire en texte libre | `FournisseurController` |
| 30 | Dépenses hors PIP et leur circuit de validation | P | Lignes hors PTBA, sans validation | `LigneHorsController` |
| 31 | Tableaux de bord organisation / administrateur | P | Tableau de bord de l'organisation ; pas de consolidation entre organisations (conséquence du n° 2) | `TableauDeBordController`, `PlateformeController` |
| 32 | Les 15 rapports | P | 13 états. La liste des 15 est dans le cahier des charges absent | `EtatsService` |
| 33 | Détail au clic sur un montant | P | Indicateurs chiffrés cliquables ; graphiques non | vues `tableau-de-bord`, `ptbas/onglets` |
| 34 | jQuery + AJAX, erreurs 422 sous les champs | **C** | Ni jQuery ni AJAX. Erreurs sous les champs après redirection, fenêtre rouverte, bouton désactivé à l'envoi | `resources/js/app.js`, `components/champ.blade.php` |
| 35 | Pagination serveur, pas de N+1 | P | Listes paginées ; arbre du PTBA et tableau de bord calculés à chaque affichage ; pas de test de charge | `ArbreBudgetaire`, `TableauDeBordController` |

**Bilan :** le socle (isolation, audit, montants, verrous, imports, états) est réutilisable tel quel. Le cœur de la
refonte, c'est-à-dire circuits versionnés, événements, validation, devises et projets, n'existe pas. Six points
contredisent des décisions validées le 2026-11-29 et le 2026-12-07 (§6).

## 3. Analyse de `ptba.xlsx`

- **Feuilles** : « Terroirs 26 » (seule utile) et « Sheet1 » (vide).
- **Bandeau** (lignes 1 à 9) : intitulé du projet, ministère, projet, « Plan de travail et budget annuel 2026 ».
  Fusions A1:Y1, A2:Y2, B5:Y5, B7:J7, B9:D9.
- **En-tête sur deux lignes** (11-12) : A Code, B Libellés, C Poids, D-E Budget prévisionnel (FCFA, Devise),
  F-G Financement (PNUD (Don), Etat), H Résultats, I Indicateur de mesure, J Unité, K Valeur cible,
  L-W Période de réalisation (J…D), X-Y Acteurs (Responsables, Structures impliquées).
  Fusions verticales A11:A12, B11:B12, C11:C12, H11:H12 à K11:K12 ; horizontales D11:E11, F11:G11, L11:W11, X11:Y11.
- **Corps** : « Composante n : … » (sans montant), « Résultat n.m … » (sous-totaux par formule), « Activité n.m.p : … »
  (montants saisis par source). Les codes sont dans le libellé, la colonne A est vide.
- **Formules** : Poids `=D15/D27` ; Budget `=SUM(F15:G15)` ; Devise `=D15/550` (taux fixe codé dans la formule,
  probablement EUR) ; sous-totaux `=SUM(D15:D17)`. **Anomalie du fichier** : le résultat 4 fait `F=SUM(F20:F24)` au
  lieu de `F20:F26` (sans effet ici, ces cellules valent 0).
- **Total** : ligne 27 « Total général » (A27:B27 fusionnées) = 350 000 000 FCFA (PNUD 50 M, État 300 M).
- **Pied** : lignes 29 à 37, signatures et lieu, à ignorer.
- **Plusieurs valeurs par cellule** : indicateurs, unités et cibles séparés par des retours à la ligne.
- **Déjà pris en charge** par l'import au format ministère du 2026-12-07, sauf le niveau Résultat (ignoré à ta
  demande ; à rétablir si la hiérarchie du prompt est confirmée). La colonne Devise n'est pas lue.

## 4. Failles et risques de régression

### Sécurité (audit ciblé, ce n'est pas une revue complète)
Aucune faille critique trouvée dans les points vérifiés : portée globale, requêtes brutes, téléchargement des
pièces, limitation des connexions, `{!! !!}` (une seule occurrence, texte fixe). Points à traiter :
1. **Absence de Policies.** Les droits sont répartis entre `Gate::before`, les middlewares et les services. Une
   nouvelle route peut en oublier un, et la refonte en ajoute beaucoup.
2. **Validation dans les contrôleurs** (32 cas) : les règles sont moins faciles à relire et à tester.
3. `.env.example` : `APP_DEBUG=true` et `SEED_DEMO=true` conviennent en local. Il faut une liste de contrôle de mise
   en production. `DemoSeeder` refuse déjà la production. Le mot de passe de démonstration est public dans `docs/`.
4. Tables `workflow_*` inutilisées : à réutiliser ou retirer, sinon la refonte crée une confusion.
5. « L'administrateur général voit tout » **affaiblit** l'isolation actuelle. Si tu le confirmes : lecture seule,
   chaque consultation journalisée.

### Régression
- **Chaîne de la dépense** : passer de trois tables à des événements touche `SituationRepository`, `CreditRepository`,
  `ControleCredits`, 13 états, le tableau de bord, les plafonds TDR et marchés, `DemoSeeder`, 3 fichiers de tests et
  2 scénarios E2E. Il faut un double calcul (ancien et nouveau) comparé au franc près pendant la transition.
- **Ordre des phases** : le circuit par défaut demandé (Ordonnancement → Engagement → Décaissement) inverse l'ordre
  actuel (Engagement → Mandatement → Décaissement). Le sens de « disponible » change.
- **Retour de la validation** : tous les tests supposent qu'une saisie compte dès son enregistrement.
- **PTBA « validé » obligatoire** : les PTBA en cours deviennent non saisissables tant qu'ils ne sont pas validés.
- **Niveau Résultat** : les activités existantes, placées directement sous une composante, doivent recevoir un parent.
- **Déclencheurs MySQL** : les nouvelles tables d'événements doivent recevoir les mêmes protections (pas de
  suppression, journal en ajout seul).
- **Volumétrie** : la situation est recalculée à chaque affichage. Les événements à une date demandent des index
  `(organisation_id, type_phase, date_evenement)`.

## 5. Modèle de données cible

### À conserver
Socle, référentiels, fournisseurs, marchés (et avenants, étapes, livrables, factures), TDR, indicateurs, cibles,
programmations physiques, réalisations, mobilisations, pièces, journal, imports, comptes de trésorerie, accès
d'assistance.

### À modifier (colonnes ajoutées, nullables ou avec valeur par défaut ; rien n'est supprimé)
| Table | Changement |
|---|---|
| `organisations` | `separation_taches` (bool, vrai par défaut), `devise` (`XOF`) |
| `ptbas` | `projet_id` nullable (vide = « PTBA hors projet ») ; statuts `brouillon`, `valide`, `cloture` (conversion : `en_execution` → `valide`, `archive` → `cloture` + `archive_le`) ; `valide_par`, `valide_le` |
| `ptba_elements` | type `resultat` en plus de `composante` et `activite` ; règle Composante → Résultat → Activité |
| `credits` | rester par ligne × source **ou** passer à activité × source (question Q7) |
| `sources_financement` | `devise` (XOF par défaut) |

### À créer
| Table | Colonnes principales | Index et contraintes |
|---|---|---|
| `projets` | organisation, code, intitulé, rubrique PIP, dates, statut | unique (organisation, code) |
| `circuits` | organisation, code, libellé, portée (`ptba`, `hors_pip`), actif | unique (organisation, code) |
| `circuit_versions` | circuit, numéro, statut (brouillon, publiée, retirée), publiée le / par | unique (circuit, numéro) ; une version publiée n'est plus modifiable |
| `circuit_phases` | version, ordre, libellé, `type` (engagement, ordonnancement, decaissement, autre), validation requise, pièces requises | unique (version, ordre) ; exactement une phase `decaissement` par version (service + test) |
| `operations` | organisation, référence, **version de circuit figée**, rattachement (ptba, hors_pip), PTBA, activité, source, fournisseur ou bénéficiaire, objet, devise | index (organisation, activité, source) |
| `evenements` | opération, phase, `type_phase` (copié et figé), nature (réalisation, annulation, rectification), événement d'origine, montant `DECIMAL(18,2)`, devise, taux `DECIMAL(18,6)`, contre-valeur XOF `DECIMAL(18,2)`, **date de l'événement**, date de saisie, saisi par, statut (en attente, validé, rejeté), validé par / le, motif, jeton | unique (organisation, jeton) ; index (organisation, type_phase, date) et (opération, phase, statut) ; déclencheur anti-suppression |
| `mouvements_budget` | organisation, PTBA, nature (révision, virement), activité et source d'origine et de destination, ancien et nouveau montant, motif, date, auteur | ajout seul |

Relations : projet 1-n PTBA ; PTBA 1-n éléments (composante → résultat → activité) ; activité × source → crédit ;
opération n-1 version de circuit ; opération 1-n événements ; événement n-1 phase.
Hors PIP : une opération `hors_pip` porte sur une ligne hors PTBA (existant). Seuls ses événements validés de type
`decaissement` comptent comme décaissés.

## 6. Plan de migration des données existantes

1. **Sauvegarde** (`scripts/sauvegarde.ps1`), puis répétition complète sur une **copie** de `gestion_ptba`.
2. **Migrations additives uniquement** : nouvelles tables et colonnes. Aucune table supprimée. Les tables
   `engagements`, `mandatements`, `decaissements` et `degagements` sont gardées en lecture.
3. Pour chaque organisation, deux circuits :
   - « Historique v1 » : Engagement (`engagement`) → Mandatement (`ordonnancement`) → Décaissement (`decaissement`),
     rattaché à toutes les opérations existantes (règle 4 : une opération garde son circuit) ;
   - « Par défaut v1 » : Ordonnancement → Engagement → Décaissement, pour les nouvelles opérations.
4. Recopie : un engagement donne une opération et son événement `engagement` ; un mandat donne un événement
   `ordonnancement` ; un paiement donne un événement `decaissement` ; un dégagement donne une rectification négative
   à sa date ; une saisie annulée donne l'événement plus son annulation à `annule_le`. Tous en statut validé (ils
   comptaient déjà). Chaque événement garde la référence de sa ligne d'origine.
5. Statuts PTBA convertis (§5). Niveau Résultat : chaque composante qui contient des activités reçoit un résultat
   « Résultat à préciser » (à confirmer, Q2).
6. **Contrôle** : totaux par activité × source × phase identiques au franc près avant et après, et toutes les pages
   affichées sans erreur. Sinon, restauration de la sauvegarde.
7. Bascule des lectures (situation, états), puis des écritures, lot par lot.

## 7. Questions ouvertes (à trancher avant le lot 1)

| # | Question | Pourquoi |
|---|---|---|
| Q1 | **Décidé : aucune validation par défaut.** Le logiciel suit les étapes jusqu'au décaissement : une saisie compte dès son enregistrement. Option par phase « validation nécessaire » : si elle est cochée, l'événement est en attente (il réserve son montant), ne compte qu'une fois validé, et la séparation des tâches s'applique ; l'écran des validations ne concerne que ces phases. |
| Q2 | Le niveau **Résultat** revient-il dans la hiérarchie ? Si oui, que faire des activités déjà placées sous une composante (résultat « à préciser ») ? Et l'import doit-il alors lire les lignes « Résultat » ? | Tu as choisi de l'ignorer le 2026-12-07 |
| Q3 | **Validé :** circuit par défaut Ordonnancement → Engagement → Décaissement ; opérations existantes sur le circuit « Historique ». |
| Q4 | **jQuery** : l'application n'en contient pas. Faut-il l'ajouter (nouveau paquet, ~30 Ko) ou faire l'AJAX en JavaScript natif (`fetch`), sans aucun paquet ? | Le prompt demande de « conserver » une pile qui n'existe pas |
| Q5 | **Décidé : administrateur général en lecture et écriture** sur toutes les organisations. Chaque action de la plateforme est journalisée : qui, quoi, quand, sur quelle organisation, IP, anciennes et nouvelles valeurs, avec la mention « administrateur général ». Journal consultable par utilisateur, organisation, action, objet et période. |
| Q6 | **Décidé : pas de cycle de statut du PTBA** (ni brouillon, ni validé). Un PTBA importé est considéré comme la version validée et sert aussitôt à l'exécution. Les changements de budget restent tracés au journal et ne descendent jamais sous le consommé. |
| Q7 | **Décidé : répartition par bailleur (source) à chaque niveau.** Chaque activité porte son budget par source, suivi aussi en exécution par source. Si la répartition par source est fixée au niveau de la composante, l'exécution la respecte aussi. Les budgets des activités s'agrègent à la composante puis au PTBA. Si les montants sont fixés au niveau du PTBA (ou de la composante), les niveaux inférieurs s'inscrivent dans cette enveloppe, source par source. Contrôle à chaque niveau où une enveloppe est définie. |
| Q8 | **Validé :** projet (code, intitulé, rubrique PIP, direction, dates, coût total, statut) ; un PTBA par projet et par exercice ; « PTBA hors projet » sinon. |
| Q9 | **Décidé : FCFA (XOF) par défaut.** Autres devises possibles sur un événement, avec taux saisi et contre-valeur XOF ; contrôles et consolidation en XOF. |
| Q10 | **Validé :** programmation financière mensuelle par activité, facultative et indicative, comparée aux décaissements ; programmation physique conservée. |
| Q11 | **Validé :** travail d'après le prompt et `CONCEPTION.md` ; liste des 15 rapports soumise au lot 12. |
| Q12 | **Validé :** événement en attente modifiable ou retiré par son auteur (tracé) ; événement enregistré ou validé corrigé par rectification ou annulation motivée, à sa propre date. |

## 8. Décisions sur les questions ouvertes (2026-12-08)

| # | Proposition |
|---|---|
| Q1 | Validation **réglable par phase** dans le circuit (case « validation requise »). Circuit par défaut : validation sur les trois phases. Un événement en attente réserve son montant ; seuls les validés comptent dans les réalisations. Séparation des tâches réglable par organisation, active par défaut. Les saisies existantes deviennent des événements validés. |
| Q2 | **Décidé le 2026-12-08 : la hiérarchie reste PTBA → Composante → Activité.** Les lignes « Résultat » du fichier restent ignorées à l'import. Évaluation à deux niveaux (note de l'utilisateur) : l'activité est évaluée sur ses résultats attendus, c'est-à-dire ses livrables ou extrants (colonnes Résultats, Indicateur, Unité, Cible) ; la composante agrège l'avancement de ses activités pondéré par leur poids (part du budget, comme la colonne « Poids » du fichier). Existe déjà dans `SuiviPhysiqueService`. L'avancement budgétaire agrégé reste calculé sur les montants cumulés (règle 7), jamais en moyenne de taux. |
| Q3 | Suivre le prompt : circuit par défaut **Ordonnancement → Engagement → Décaissement**, cohérent avec les soldes de la règle 11. Comme c'est une donnée paramétrable, une organisation peut publier un autre ordre. Les opérations existantes gardent le circuit « Historique » (Engagement → Mandatement → Décaissement). |
| Q4 | **Décidé le 2026-12-08 : jQuery + AJAX.** jQuery installé par npm et servi en local (aucun CDN), dans le bundle Vite. Un module commun gère le jeton CSRF, les erreurs 422 sous les champs et le bouton désactivé pendant l'envoi, sans script dans les pages. |
| Q5 | Administrateur général : **lecture seule** sur toutes les organisations (consultation, consolidation, exports), aucune saisie. Chaque consultation d'une organisation est journalisée. L'accès d'assistance ne sert plus qu'à intervenir à la demande d'une organisation. |
| Q6 | Brouillon (structure libre) → **validé** par un utilisateur qui a la permission `ptba.valider` (Administrateur par défaut) → clôturé. Après validation, le budget ne change que par **révision ou virement** historisé, jamais sous le consommé. Réouverture d'un PTBA clôturé avec motif. Les PTBA « en cours » actuels deviennent « validés ». |
| Q7 | Budget, financements et disponible par **activité × source**. Les lignes budgétaires ne servent plus que pour les dépenses hors PIP. Migration : somme des lignes de chaque activité par source (l'import en crée déjà une par activité). |
| Q8 | Projet : code, intitulé, rubrique PIP, direction responsable, dates, coût total, statut (en cours, clôturé). **Un PTBA par projet et par exercice** ; un PTBA sans projet apparaît en « PTBA hors projet ». |
| Q9 | Table `devises` gérée par l'administrateur (XOF, EUR, USD au départ). Budgets en XOF. Un événement peut être en devise : taux saisi obligatoire (EUR proposé à 655,957, parité fixe), contre-valeur XOF arrondie à 2 décimales. Contrôles et consolidation en XOF. |
| Q10 | Programmation financière mensuelle **par activité**, facultative et indicative (somme ≤ budget de l'activité), comparée aux décaissements du mois. La programmation physique actuelle est conservée. |
| Q11 | Sans le cahier des charges, je travaille d'après le prompt et `CONCEPTION.md`. Au lot 12, je soumets la liste des 15 rapports avant de les écrire. |
| Q12 | Événement **en attente** : son auteur peut le modifier ou le retirer (tracé). Événement **validé** : jamais modifié ; correction par une rectification (+ ou −) ou une annulation, avec motif, à leur propre date. |
