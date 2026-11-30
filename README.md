# Plateforme PTBA et suivi budgétaire

Application de **reporting** multi-organisation : Plans de Travail et Budgets Annuels (composantes →
activités), TDR et marchés, chaîne de la dépense (engagement → mandatement → décaissement), dépenses hors
PTBA, rapports, Excel et audit. Aucun circuit de validation.

Laravel 13 · PHP 8.3 · MySQL 8.4 · Bootstrap 5 · Pest 4 · Playwright.

## Documentation
| Document | Contenu |
|---|---|
| [Installation](docs/INSTALLATION.md) | poste de développement, mise à jour, production, tests |
| [Guide utilisateur](docs/GUIDE_UTILISATEUR.md) | profils et parcours |
| [Sauvegarde et restauration](docs/SAUVEGARDE.md) | procédures vérifiées |
| [Comptes de test](docs/COMPTES_DE_TEST.md) | données « DÉMO » (jamais en production) |
| [Suivi](docs/SUIVI.md) | décisions, état d'avancement, limites |
| [Conception](docs/CONCEPTION.md) | conception initiale (partiellement remplacée, voir son en-tête) |
## Démarrage rapide (Laragon, MySQL démarré)
```powershell
$env:Path = "C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64;C:\laragon\bin\nodejs\node-v22;$env:Path"
php artisan serve --port=8010
```
Puis <http://127.0.0.1:8010> avec un [compte de test](docs/COMPTES_DE_TEST.md).

## Principes garantis
Cloisonnement par organisation fermé par défaut · montants en `DECIMAL(18,2)` et calcul décimal exact ·
plafonds (crédits, TDR, marché, budget de composante) revérifiés sous verrou · aucune suppression d'une saisie
de dépense (déclencheurs MySQL), seulement correction ou annulation motivée · journal d'audit en ajout seul ·
taux calculés sur les montants cumulés.
