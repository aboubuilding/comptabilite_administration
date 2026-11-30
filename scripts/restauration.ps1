# Restauration d'une sauvegarde dans une base VIDE.
# Usage : .\scripts\restauration.ps1 -Dossier <sauvegarde> -Base <base_cible> [-AvecPieces]
param(
    [Parameter(Mandatory = $true)][string]$Dossier,
    [Parameter(Mandatory = $true)][string]$Base,
    [switch]$AvecPieces,
    [string]$Mysql = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin'
)
$ErrorActionPreference = 'Stop'
$racine = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path

function Lire-Env($cle) {
    $ligne = Get-Content (Join-Path $racine '.env') | Where-Object { $_ -match "^$cle=" } | Select-Object -First 1
    if ($ligne) { return ($ligne -replace "^$cle=", '').Trim('"') }
    return ''
}

if ($Base -notmatch '^[A-Za-z0-9_]+$') { throw 'Nom de base invalide.' }

# Verification des empreintes avant toute ecriture
Get-Content (Join-Path $Dossier 'empreintes.sha256') | ForEach-Object {
    $empreinte, $nom = $_ -split '\s+', 2
    if ((Get-FileHash (Join-Path $Dossier $nom) -Algorithm SHA256).Hash -ne $empreinte) { throw "Fichier altere : $nom" }
}

$env:MYSQL_PWD = Lire-Env 'DB_PASSWORD'
$cnx = @("--host=$(Lire-Env 'DB_HOST')", "--port=$(Lire-Env 'DB_PORT')", "--user=$(Lire-Env 'DB_USERNAME')")
$client = Join-Path $Mysql 'mysql.exe'

& $client @cnx -e "CREATE DATABASE IF NOT EXISTS $Base CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
$tables = & $client @cnx -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$Base'"
if ([int]$tables -gt 0) { throw "La base $Base n'est pas vide : restauration refusee pour ne rien ecraser." }

$sql = (Join-Path (Resolve-Path $Dossier).Path 'base.sql').Replace('\', '/')
& $client @cnx --default-character-set=utf8mb4 $Base -e "source $sql"
if ($LASTEXITCODE -ne 0) { throw 'Echec de la restauration.' }
Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue

if ($AvecPieces -and (Test-Path (Join-Path $Dossier 'pieces.zip'))) {
    $cible = Join-Path $racine 'storage\app\private'
    if (Test-Path (Join-Path $cible 'organisations')) { throw 'Des pieces existent deja : deplacez-les avant de restaurer.' }
    Expand-Archive -Path (Join-Path $Dossier 'pieces.zip') -DestinationPath $cible
}
Write-Output "Restauration terminee dans la base $Base."
