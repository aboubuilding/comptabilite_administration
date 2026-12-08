# Plateforme PTBA et suivi budgétaire

Application Laravel multi-organisation de **reporting** : PTBA, financements, chaîne de la dépense.
Priorités : fiabilité des montants > traçabilité > sécurité des accès > suivi > ergonomie.

## Début de session
Lire `docs/SUIVI.md`, puis seulement ce qui sert à la phase en cours
(`docs/audit.md` pour la refonte du 2026-12-08, `docs/CONCEPTION.md`, `docs/ANALYSE_REFERENCE.md`).
Refonte en cours (circuits versionnés, événements, projets PIP) : tant que ses questions ne sont pas tranchées,
les règles ci-dessous restent en vigueur. Modèle Excel de référence : `ptba.xlsx` (racine).
Le cahier des charges est le message initial de l'utilisateur ; sa synthèse est dans `docs/`.
Une phase n'est ouverte qu'après validation explicite, notée dans `docs/SUIVI.md`.

## Environnement
- Windows + Laragon, sans Docker. Projet : ce dossier.
- Utiliser les binaires Laragon (le PATH pointe vers XAMPP, PHP 8.2) :
  - PHP : `C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe`
  - Composer : le PHP ci-dessus + `C:\laragon\bin\composer\composer.phar`
  - Node : `C:\laragon\bin\nodejs\node-v22\`
  - MySQL : `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\`
- Bases propres au projet : `gestion_ptba` (travail), `gestion_ptba_test`, `gestion_ptba_e2e`.
- Aucune tâche en file d'attente à ce jour. CSS, JS, polices, icônes en local (aucun CDN).
- Le dossier n'est pas vide : installer Laravel dans un dossier temporaire puis déplacer
  sans écraser `CLAUDE.md` ni `docs/`.

- Tests : `php vendor\bin\pest` ; E2E : `npm run test:e2e` (détails : `docs/INSTALLATION.md`).
  Après une modification de vue : `php artisan view:cache` détecte les erreurs de compilation.
  Blade ignore un `@endif` collé à un mot ou à `</x-slot:…>`. Une apostrophe non échappée dans un
  `@foreach` laisse la directive non compilée sans erreur de `view:cache` : lancer les tests de pages.

## Référence (LECTURE SEULE)
`C:\laragon\www\direction_environnement` : ne rien y modifier ni exécuter
(ni migration, composer, npm) ; ne copier ni `.env`, ni secrets, ni données.

## Architecture
Contrôleurs minces → FormRequests → Services → Repositories (interfaces dans
`App\Repositories\Interfaces`) → Models. Policies, Gates, Middleware pour les droits.
Administrateur général (plateforme) : lecture et écriture dans toutes les organisations, chaque action
journalisée. Trois profils d'organisation (`config/droits.php`) : Administrateur, Directeur (consulte), Comptable (consulte et
saisit). Ne jamais tester le nom d'un rôle : seules les permissions comptent.

## Règles non négociables
1. Isolation par `organisation_id` (portée globale + policies + test d'accès croisé par
   module), y compris fichiers, exports, jobs, notifications.
2. Montants `DECIMAL(18,2)`, calcul décimal exact (bcmath), jamais de `float`.
3. Opérations financières en transaction avec `lockForUpdate` et revérification des plafonds.
   Ordre des verrous : PTBA → projet PIP → ligne → source → marché → TDR → engagement → mandat → décaissement.
4. Aucune suppression physique d'une saisie de dépense : correction ou annulation motivée et tracée.
5. Journal d'audit en ajout seul.
6. Validation facultative, par phase du circuit, décochée par défaut : sans elle, une saisie compte dès son
   enregistrement ; avec elle, l'événement réserve son montant en attente, ne compte qu'une fois validé, et
   son auteur ne le valide pas. Les dépassements (crédits, TDR, marché, enveloppes par source) sont bloqués.
7. Taux agrégés sur les montants cumulés, jamais en moyenne de taux.

## Interface
AJAX avec jQuery (décidé le 2026-12-08), installé par npm, servi en local : jeton CSRF, erreurs 422 sous les champs,
bouton désactivé pendant l'envoi.
Formulaire de moins de 5 champs en fenêtre modale (sauf connexion), deux champs par ligne,
en-tête par groupe de champs, icône sur chaque bouton (contrôlé par `tests/Support/ReglesInterface.php`).

## Méthode
Petits lots, tests écrits avec le code. Aucun écran ou bouton décoratif. Pas de données
fictives en production (seeders de démo séparés, libellés « DÉMO »). Tout en français,
FCFA. Demander avant toute commande destructive et avant de changer une décision validée.
En cas d'ambiguïté budgétaire, poser la question.
