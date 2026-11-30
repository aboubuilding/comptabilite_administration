# Sauvegarde et restauration

## Ce qu'il faut sauvegarder
1. La base MySQL, **déclencheurs compris**.
2. Les pièces jointes : `storage/app/private/organisations/`.
3. La clé `APP_KEY` du `.env`, **à part et en lieu sûr**. Sans elle, les coordonnées bancaires chiffrées et les
   secrets de double authentification sont irrécupérables.

## Sauvegarder
```powershell
.\scripts\sauvegarde.ps1 -Destination D:\sauvegardes-ptba
```
Crée un dossier daté : `base.sql`, `pieces.zip`, `empreintes.sha256`. Le script ne contient pas `APP_KEY`.
Planification quotidienne (à adapter) :
```powershell
schtasks /Create /TN "Sauvegarde PTBA" /SC DAILY /ST 20:00 /TR "powershell -ExecutionPolicy Bypass -File C:\laragon\www\comptabilite_administration\scripts\sauvegarde.ps1 -Destination D:\sauvegardes-ptba"
```
Les sauvegardes contiennent des données sensibles : copie hors du serveur, chiffrement, accès restreint,
durée de conservation à fixer par l'organisation.

## Restaurer
La restauration vérifie les empreintes et **refuse une base non vide** : elle n'écrase rien.
```powershell
.\scripts\restauration.ps1 -Dossier D:\sauvegardes-ptba\20261129-200000 -Base gestion_ptba_restauree -AvecPieces
```
Puis : pointer `DB_DATABASE` vers la base restaurée, remettre l'`APP_KEY` d'origine, `php artisan optimize:clear`.
`-AvecPieces` refuse d'écraser des pièces existantes : déplacez d'abord le dossier.

## Contrôles après restauration
- 7 déclencheurs présents : `SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema='<base>';`
- Nombre et total des engagements identiques à l'origine.
- Ouvrir un dossier avec pièce jointe et la télécharger.

Testé le 29/11/2026 sur la base de démonstration : restauration dans une base temporaire, avec le même nombre
d'engagements, le même total, le même nombre de lignes d'audit et les 7 déclencheurs. La restauration des pièces
(`-AvecPieces`) n'a pas été rejouée. **Répétez un essai de restauration au moins chaque trimestre.**
