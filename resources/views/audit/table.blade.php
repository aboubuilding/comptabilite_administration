@php $avecOrganisation ??= false; @endphp
<table class="table table-sm" data-testid="journal"><thead><tr><th>Date et heure</th><th>Utilisateur</th>@if ($avecOrganisation)<th>Organisation</th>@endif<th>Action</th><th>Donnée</th><th>Anciennes et nouvelles valeurs</th><th>Motif</th></tr></thead><tbody>
@forelse ($entrees as $j)
    <tr><td class="text-nowrap">{{ $j->created_at->format('d/m/Y H:i:s') }}</td><td>{{ $j->utilisateur?->name ?? 'Système' }}@if ($j->par_administrateur_general) <span class="badge text-bg-warning">administrateur général</span>@endif<div class="small text-muted">{{ $j->ip }}</div></td>
        @if ($avecOrganisation)<td>{{ $j->organisation?->sigle ?? 'Plateforme' }}</td>@endif
        <td>{{ str_replace('_', ' ', $j->action) }}@if ($j->route)<div class="small text-muted">{{ $j->methode }} {{ $j->route }}</div>@endif</td>
        <td>{{ $j->objet_type }} {{ $j->objet_libelle }}</td>
        <td class="small">
            @if ($j->avant || $j->apres)
                <details><summary>Voir</summary>
                    <table class="table table-sm small mb-0"><thead><tr><th>Champ</th><th>Avant</th><th>Après</th></tr></thead><tbody>
                    @foreach (array_keys(($j->avant ?? []) + ($j->apres ?? [])) as $k)
                        @php $fmt = fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v; @endphp
                        <tr><td>{{ $k }}</td><td class="text-break">{{ \Illuminate\Support\Str::limit($fmt($j->avant[$k] ?? ''), 300) }}</td><td class="text-break">{{ \Illuminate\Support\Str::limit($fmt($j->apres[$k] ?? ''), 300) }}</td></tr>
                    @endforeach
                    </tbody></table>
                </details>
            @endif
        </td><td class="small">{{ $j->motif }}</td></tr>
@empty
    <tr><td colspan="{{ $avecOrganisation ? 7 : 6 }}" class="text-muted">Aucune entrée.</td></tr>
@endforelse
</tbody></table>
