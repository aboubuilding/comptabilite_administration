<table class="table table-sm" data-testid="journal"><thead><tr><th>Date et heure</th><th>Utilisateur</th><th>Action</th><th>Donnée</th><th>Anciennes et nouvelles valeurs</th><th>Motif</th></tr></thead><tbody>
@forelse ($entrees as $j)
    <tr><td class="text-nowrap">{{ $j->created_at->format('d/m/Y H:i:s') }}</td><td>{{ $j->utilisateur?->name ?? 'Système' }}<div class="small text-muted">{{ $j->ip }}</div></td><td>{{ str_replace('_', ' ', $j->action) }}</td>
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
    <tr><td colspan="6" class="text-muted">Aucune entrée.</td></tr>
@endforelse
</tbody></table>
