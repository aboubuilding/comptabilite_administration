# Installation

## 1. Prérequis
| Outil | Version testée |
|---|---|
| PHP | 8.3.30 avec `bcmath`, `intl`, `gd`, `zip`, `mbstring`, `pdo_mysql`, `fileinfo`, `openssl` |
| Composer | 2.9 |
| Node.js / npm | 22 / 10 |
| MySQL | 8.4 (MariaDB non testé) |

Sur le poste de développement, le `PATH` pointe vers XAMPP (PHP 8.2) : placez d'abord Laragon.
```powershell
$env:Path = "C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64;C:\laragon\bin\nodejs\node-v22;C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin;$env:Path"
```

## 2. Poste neuf
Procédure vérifiée à partir des seules sources, dans un dossier vierge.
```powershell
php C:\laragon\bin\composer\composer.phar install
npm ci
Copy-Item .env.example .env
php artisan key:generate
mysql -u root -e "CREATE DATABASE gestion_ptba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
# Adaptez DB_USERNAME / DB_PASSWORD dans .env
php artisan migrate
npm run build
```
Aucune donnée n'est créée par `migrate`. Ensuite, au choix :

- **Démonstration** : `php artisan db:seed` charge les données « DÉMO » si `SEED_DEMO=true` dans `.env`
  (valeur par défaut de `.env.example` ; toujours refusé en production). Équivalent explicite :
  `php artisan db:seed --class=DemoSeeder`. Base déjà remplie : `php artisan migrate:fresh --seed` (efface tout).
  [Comptes](COMPTES_DE_TEST.md).
- **Usage réel** : mettre `SEED_DEMO=false`, puis `php artisan ptba:super-admin votre@courriel "Votre nom"` (le mot de passe est demandé).
  Les organisations s'inscrivent ensuite depuis la page publique et vous les approuvez.

### Droits MySQL
Les migrations créent des **déclencheurs** (journal en ajout seul, interdiction de supprimer une saisie
soumise). Le compte de migration doit avoir le privilège `TRIGGER`. Si le journal binaire est actif et que ce
compte n'est pas administrateur, réglez `log_bin_trust_function_creators=1`.

## 3. Lancer l'application
**Immédiat :** `php artisan serve --port=8010`, puis <http://127.0.0.1:8010>. Si ce port est déjà pris par une
autre application, choisissez-en un autre, sauf le 8099 réservé aux tests E2E.

**Apache (`http://gestion-ptba.test`)** : dans Laragon, choisissez PHP 8.3, copiez
[apache-gestion-ptba.test.conf](apache-gestion-ptba.test.conf) dans `C:\laragon\etc\apache2\sites-enabled\`,
ajoutez `127.0.0.1  gestion-ptba.test` au fichier `hosts` (droits administrateur), rechargez Apache.
Cette étape modifie le système : elle n'a pas été exécutée ni testée pendant le développement.

### Mettre à jour une base existante
1. Sauvegardez : `.\scripts\sauvegarde.ps1`.
2. `php artisan migrate`, puis `npm run build`.

La migration `2026_11_29_200000_supprimer_la_validation` **ne s'annule pas** (retour : restaurer la sauvegarde).
Elle marque « annulées », avec un motif, les saisies qui n'étaient pas validées ; place les PTBA « En cours » ;
retire les axes, objectifs, opérations et tâches (leur contenu remonte ; une activité sans composante reçoit une
« Composante à renommer ») ; calcule le budget de chaque composante ; ramène les comptes aux trois profils
(administrateur ; directeur, responsable de direction et auditeur → Directeur ; les autres → Comptable).
Les montants comptés ne changent pas.

## 4. Production
1. `.env` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `SESSION_SECURE_COOKIE=true`,
   un compte MySQL dédié (jamais `root`).
2. `composer install --no-dev --optimize-autoloader`, `npm ci`, `npm run build`, `php artisan migrate --force`,
   `php artisan optimize`.
3. HTTPS obligatoire. La racine web est `public/`. `storage/` et `bootstrap/cache/` doivent être inscriptibles.
4. La version actuelle ne met aucune tâche en file d'attente : aucun worker n'est nécessaire.
5. [Sauvegardes](SAUVEGARDE.md) planifiées, et `APP_KEY` conservée à part.
6. PHP : `upload_max_filesize` et `post_max_size` ≥ 12M (pièces limitées à 10 Mo).

La politique de sécurité de contenu est envoyée hors environnement `local`. Les données de démonstration sont
refusées quand `APP_ENV=production`.

## 5. Tests
Les trois bases sont distinctes : `gestion_ptba` (travail), `gestion_ptba_test` (Pest),
`gestion_ptba_e2e` (Playwright). **Les suites de tests vident leurs bases** : ne les pointez jamais ailleurs.
```powershell
mysql -u root -e "CREATE DATABASE gestion_ptba_test; CREATE DATABASE gestion_ptba_e2e;"
php vendor\bin\pest                       # unitaires, fonctionnels, concurrence (environ 10 min sur le poste de développement)

Copy-Item .env.e2e.example .env.e2e
php artisan key:generate --env=e2e
npx playwright install chromium
npm run build
npm run test:e2e                          # recrée gestion_ptba_e2e puis joue les scénarios
npm run test:e2e:rapport
npm run guide:pdf                         # régénère resources/guides/guide-administrateur.pdf (captures des données DÉMO)
```
`phpunit.xml` fixe la base de test. Les tests de concurrence lancent des processus PHP en parallèle.
Si PHP est ailleurs, définissez `PHP_BIN` avant Playwright. Port E2E réservé : 8099.
