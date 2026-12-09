# Comptes de test (données « DÉMO »)

> Réservés aux essais. Le seeder est refusé en production ; ne réutilisez jamais ce mot de passe.

**Mot de passe commun : `Demo@PTBA2026`**

| Courriel | Profil | Organisation |
|---|---|---|
| `superadmin@demo.test` | Super Administrateur de la plateforme (approuve les organisations ; aucune donnée sans autorisation) | — |
| `admin@demo.test` | **Administrateur** : toutes les fonctionnalités | Ministère DÉMO de la Planification |
| `directeur@demo.test` | **Directeur** : consultation | Ministère |
| `comptable@demo.test` | **Comptable** : consultation et saisie | Ministère |
| `admin.eau@demo.test` | Administrateur | Agence DÉMO de l'Eau |
| `directeur.eau@demo.test` | Directeur | Agence |
| `comptable.eau@demo.test` | Comptable | Agence |

« Office DÉMO des Archives » attend l'approbation du Super Administrateur (`demande@demo.test`, inactif
jusque-là). Après 5 échecs de connexion en une minute, le compte est temporairement bloqué.

> Ces comptes sont créés par `DemoSeeder` sur une base vide. Une base convertie depuis l'ancienne version garde
> ses anciens comptes, ramenés aux trois profils.

## Données présentes
- Exercices 2025 (clôturé), 2026 (ouvert), 2027 (en préparation).
- `PTBA-DPSE-2026` : composantes C1 (65 M) et C2 (37 M). Budget initial figé à 100 000 000 FCFA
  (40 + 35 + 15 + 10 M), budget actualisé à 102 000 000 (activité A2.3 ajoutée après le gel).
- Cinq TDR (dont un annulé), un marché avec avenant, étapes, livrables et facture.
- Engagements (dont une saisie en double annulée), mandats, cinq paiements, un dégagement, mobilisations.
- Résultats attendus, réalisations et activités en retard.
- `PTBA-DSI-2026` (avec sous-composante), `PTBA-DAF-2026` (points à vérifier), `PTBA-DPSE-2025` (clôturé).
- Lignes et dépenses hors PTBA, un import Excel en erreur, un accès d'assistance révoqué.
- Agence de l'Eau : `PTBA-DT-2026`.

- Lots 8 à 12 : onglet « Écarts physique et financier » (suivi physique), bénéficiaires B001 et B002 avec la dépense
  « Appui aux associations locales », file « Saisies à valider », cloche de notifications, tableau de bord de la
  plateforme (`superadmin@`), états « Dépenses par rubrique PIP », « Paiements par fournisseur et bénéficiaire »,
  « Dépenses en devises », « Saisies en attente de validation ».

## Quelques essais à faire
1. `comptable@` : ouvrir `PTBA-DPSE-2026`, **Actions** de C1 → « Gérer le budget » : saisir 60 000 000 → refus.
2. `comptable@` : **Actions** de A1.1 → « Ajouter un TDR » à 90 000 000 → refus (budget de la composante).
3. `comptable@` : engager plus que le disponible sur L1.1 / ETAT → refus.
4. `comptable@` : engager, mandater, payer une partie ; reprendre la même référence de transaction → refus.
5. `comptable@` : **Actions** du PTBA → « Exporter en Excel », puis importer le fichier dans un PTBA vide.
6. `directeur@` : consulter ; aucun bouton de saisie.
7. `admin@` : « Parcours d'une dépense ».
8. `comptable.eau@` : coller l'adresse d'un engagement du Ministère → « introuvable ».
7. `directeur@` : situation financière → cliquer sur un montant (détail au clic), puis les onglets « Activités et sources » et « Consolidation ».
8. `directeur@` : suivi physique → « Écarts physique et financier ».
9. `admin@` : Marchés et tiers → Bénéficiaires → fiche de « Association des femmes de Kara DÉMO ».
10. `superadmin@` : Plateforme → Tableau de bord.
