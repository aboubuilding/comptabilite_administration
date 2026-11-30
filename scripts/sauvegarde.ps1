# Sauvegarde : base de donnees (structure, donnees, declencheurs) et pieces jointes.
# Usage : .\scripts\sauvegarde.ps1 [-Destination D:\sauvegardes] [-Mysql C:\...\bin]
param(
    [string]$Destination = (Join-Path $PSScriptRoot '..\storage\sauvegardes'),
    [string]$Mysql = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin'
)
$ErrorActionPreference = 'Stop'
$racine = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path

function Lire-Env($cle) {
    $ligne = Get-Content (Join-Path $racine '.env') | Where-Object { $_ -match "^$cle=" } | Select-Object -First 1
    if ($ligne) { return ($ligne -replace "^$cle=", '').Trim('"') }
    return ''
}

$dossier = Join-Path $Destination (Get-Date -Format 'yyyyMMdd-HHmmss')
New-Item -ItemType Directory -Force $dossier | Out-Null

$env:MYSQL_PWD = Lire-Env 'DB_PASSWORD'
& (Join-Path $Mysql 'mysqldump.exe') --host=$(Lire-Env 'DB_HOST') --port=$(Lire-Env 'DB_PORT') --user=$(Lire-Env 'DB_USERNAME') `
    --single-transaction --triggers --routines --hex-blob --default-character-set=utf8mb4 `
    --result-file=$(Join-Path $dossier 'base.sql') $(Lire-Env 'DB_DATABASE')
if ($LASTEXITCODE -ne 0) { throw 'Echec de mysqldump.' }
Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue

$prive = Join-Path $racine 'storage\app\private'
if (Test-Path (Join-Path $prive 'organisations')) {
    Compress-Archive -Path (Join-Path $prive 'organisations') -DestinationPath (Join-Path $dossier 'pieces.zip')
}

Get-ChildItem $dossier -File | ForEach-Object { "{0}  {1}" -f (Get-FileHash $_.FullName -Algorithm SHA256).Hash, $_.Name } |
    Set-Content -Encoding ascii (Join-Path $dossier 'empreintes.sha256')

Write-Output "Sauvegarde terminee : $dossier"
Write-Output "IMPORTANT : la cle APP_KEY du fichier .env n'est pas incluse. Conservez-la separement, en lieu sur :"
Write-Output "sans elle, les coordonnees bancaires chiffrees et les secrets de double authentification sont perdus."
