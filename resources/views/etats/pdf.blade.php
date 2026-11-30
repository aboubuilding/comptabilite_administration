<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 22mm 10mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #1d2a24; }
    header { position: fixed; top: -17mm; left: 0; right: 0; height: 13mm; border-bottom: 2px solid #155c3d; }
    header img { height: 11mm; float: left; margin-right: 4mm; }
    header .org { font-size: 11px; font-weight: bold; color: #0f3d2a; }
    header .date { float: right; color: #6b7a73; }
    footer { position: fixed; bottom: -10mm; left: 0; color: #6b7a73; font-size: 7px; }
    h1 { font-size: 14px; color: #0f3d2a; margin: 0 0 2px; }
    p.sous { margin: 0 0 8px; color: #6b7a73; }
    table { width: 100%; border-collapse: collapse; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    th, td { border: 1px solid #c9d6cf; padding: 3px 4px; vertical-align: top; }
    th { background: #e3f0e9; text-align: left; }
    .montant { text-align: right; }
    tr.total td { font-weight: bold; background: #e3f0e9; }
</style>
</head>
<body>
<header>
    @if ($logo)<img src="{{ $logo }}" alt="">@endif
    <span class="date">Édité le {{ now()->format('d/m/Y à H:i') }}</span>
    <div class="org">{{ $organisation->nom }}</div>
    <div>{{ $organisation->sigle }}</div>
</header>
<footer>Montants en FCFA — Plateforme PTBA et suivi budgétaire</footer>
<h1>{{ $etat->titre }}</h1>
<p class="sous">{{ $etat->sousTitre }}</p>
@include('etats.table')
</body>
</html>
