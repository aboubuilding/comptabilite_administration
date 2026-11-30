<table class="table table-sm table-bordered" data-testid="etat">
    <thead><tr>@foreach ($etat->colonnes as [$libelle, $type])<th class="{{ $type === 'texte' ? '' : 'montant' }}">{{ $libelle }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($etat->lignes as $l)
        <tr>@foreach ($etat->colonnes as $i => [$_, $type])<td class="{{ $type === 'texte' ? '' : 'montant' }}" style="white-space:{{ $type === 'texte' ? 'pre-wrap' : 'nowrap' }}">{{ \App\Exports\EtatExporter::cellule($l[$i] ?? null, $type) }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($etat->colonnes) }}">Aucune donnée.</td></tr>
    @endforelse
    @if ($etat->totaux)
        <tr class="total">@foreach ($etat->colonnes as $i => [$_, $type])<td class="{{ $type === 'texte' ? '' : 'montant' }}">{{ \App\Exports\EtatExporter::cellule($etat->totaux[$i] ?? null, $type) }}</td>@endforeach</tr>
    @endif
    </tbody>
</table>
