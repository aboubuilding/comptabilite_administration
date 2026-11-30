<x-carte titre="Programmation et suivi physique — prévu / réalisé" :corps="false">
    <x-slot:actions>@if ($ptba->version_en_vigueur_id)<a class="btn btn-sm btn-outline-primary" href="{{ route('suivi', ['ptba_id' => $ptba->id, 'exercice_id' => $ptba->exercice_id]) }}"><i aria-hidden="true" class="bi bi-pencil-square"></i> Saisir les réalisations</a>@endif</x-slot:actions>
    <table class="table table-sm">
        <thead><tr><th>Activité / résultat attendu</th>@foreach (['T1', 'T2', 'T3', 'T4', 'S1', 'S2', 'Année'] as $c)<th class="montant">{{ $c }}</th>@endforeach<th class="montant">Réalisé</th><th class="montant">Taux</th></tr></thead>
        <tbody>
        @foreach ($activites as $a)
            <tr class="table-light"><th colspan="9"><a href="{{ route('ptbas.elements.show', [$ptba, $a['noeud']->ptba_element_id, 'version' => $version->id]) }}">{{ $a['noeud']->code }} — {{ $a['noeud']->libelle }}</a> @if ($a['en_retard'])<span class="badge text-bg-danger">En retard</span>@endif</th><th class="montant">@taux($a['taux'])</th></tr>
            @forelse ($a['indicateurs'] as $i)
                @php $somme = fn (array $serie, $debut, $fin) => \App\Support\Argent::somme(collect($serie)->filter(fn ($q, $m) => $m >= $debut && $m <= $fin)->values()); @endphp
                <tr><td class="ps-4">{{ $i['indicateur']->libelle }} <span class="small text-muted">({{ $i['indicateur']->unite }}, cible @nombre($i['cible']))</span></td>
                    @foreach ([[1, 3], [4, 6], [7, 9], [10, 12], [1, 6], [7, 12], [1, 12]] as [$d, $f])<td class="montant">@nombre($somme($i['mois'], $d, $f)) / <strong>@nombre($somme($i['mois_realise'], $d, $f))</strong></td>@endforeach
                    <td class="montant">@nombre($i['realise'])</td><td class="montant">@taux($i['taux'])</td></tr>
            @empty
                <tr><td class="ps-4 small text-muted" colspan="10">Aucun résultat attendu : activité exclue du taux physique.</td></tr>
            @endforelse
        @endforeach
        </tbody>
    </table>
</x-carte>
<x-carte titre="Détail mensuel — prévu / réalisé" :corps="false">
    <table class="table table-sm small" data-testid="detail-mensuel">
        <thead><tr><th>Indicateur</th>@foreach (['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'] as $m)<th class="montant">{{ $m }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach ($activites as $a)
            @foreach ($a['indicateurs'] as $i)
                <tr><td>{{ $a['noeud']->code }} · {{ $i['indicateur']->libelle }}</td>
                    @foreach (range(1, 12) as $m)<td class="montant">@nombre($i['mois'][$m] ?? '0') / <strong>@nombre($i['mois_realise'][$m] ?? '0')</strong></td>@endforeach</tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
</x-carte>
