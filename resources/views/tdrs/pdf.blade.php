@use('App\Support\Argent')
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $tdr->reference }}</title>
<style>
    @page { margin: 18mm 16mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1d2a24; }
    h1 { font-size: 15px; color: #0f3d2a; margin: 0 0 2px; }
    h2 { font-size: 12px; color: #0f3d2a; border-bottom: 1.5px solid #155c3d; padding-bottom: 2px; margin: 14px 0 6px; }
    .entete { text-align: center; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; }
    td, th { border: 1px solid #ccd8d2; padding: 4px 6px; text-align: left; vertical-align: top; }
    th { background: #e3f0e9; width: 30%; }
    .montant { text-align: right; }
    .texte { white-space: pre-line; }
</style>
</head>
<body>
    <div class="entete">
        <div>{{ $organisation?->nom }}</div>
        <h1>Termes de référence — {{ $tdr->reference }}</h1>
        <div>{{ $tdr->titre }}</div>
        @unless ($tdr->estActif())<div><strong>ANNULÉ — {{ $tdr->motif_annulation }}</strong></div>@endunless
    </div>
    <table>
        <tr><th>PTBA</th><td>{{ $tdr->ptba->code }} — {{ $tdr->ptba->intitule }} (exercice {{ $tdr->ptba->exercice->annee }})</td></tr>
        <tr><th>Direction</th><td>{{ $tdr->ptba->direction->libelle }}</td></tr>
        @if ($rattachement)
            @if ($rattachement['composante'])<tr><th>Composante</th><td>{{ $rattachement['composante']->code }} — {{ $rattachement['composante']->libelle }}</td></tr>@endif
            <tr><th>Activité</th><td>{{ $rattachement['activite']->code }} — {{ $rattachement['activite']->libelle }}</td></tr>
        @endif
        <tr><th>Période</th><td>{{ $tdr->date_debut?->format('d/m/Y') ?? '—' }} au {{ $tdr->date_fin?->format('d/m/Y') ?? '—' }}</td></tr>
        <tr><th>Responsable</th><td>{{ $tdr->responsable?->name ?? '—' }}</td></tr>
        <tr><th>Montant</th><td>{{ Argent::format($tdr->montant) }}</td></tr>
    </table>
    @foreach (\App\Models\Tdr::RUBRIQUES as $nom => $libelle)
        <h2>{{ $libelle }}</h2>
        <div class="texte">{{ $tdr->{$nom} ?: '—' }}</div>
    @endforeach
    <h2>Exécution au {{ now()->format('d/m/Y') }}</h2>
    <table>
        <tr><th>Mesure</th><th>Montant</th><th>Taux</th></tr>
        @foreach (['engage' => 'Engagé', 'mandate' => 'Ordonnancé', 'paye' => 'Décaissé'] as $cle => $libelle)
            <tr><td>{{ $libelle }}</td><td class="montant">{{ Argent::format($suivi[$cle]) }}</td><td class="montant">{{ Argent::formatTaux(Argent::taux($suivi[$cle], $tdr->montant)) }}</td></tr>
        @endforeach
        <tr><td>Reste à décaisser</td><td class="montant">{{ Argent::format($reste) }}</td><td></td></tr>
    </table>
</body>
</html>
