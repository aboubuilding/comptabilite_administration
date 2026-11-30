<x-layouts.app titre="Lignes et crédits hors PTBA">
    <x-slot:actions>@can('hors_ptba.gerer')<a class="btn btn-primary btn-sm" href="{{ route('lignes-hors.create') }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Nouvelle ligne</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('lignes-hors.index')"><x-champ nom="exercice_id" libelle="Exercice" :options="$exercices" :valeur="$exerciceId" :vide="false" col="col-md-2" /></x-filtres>
    <div class="row g-2 mb-3">
        <x-kpi libelle="Crédits hors PTBA" :valeur="\App\Support\Argent::format($totaux['credit'])" /><x-kpi libelle="Engagé" :valeur="\App\Support\Argent::format($totaux['engage'])" :detail="\App\Support\Argent::formatTaux($totaux['taux_engagement'])" />
        <x-kpi libelle="Décaissé" :valeur="\App\Support\Argent::format($totaux['paye'])" /><x-kpi libelle="Disponible" :valeur="\App\Support\Argent::format($totaux['disponible'])" />
    </div>
    <x-carte :corps="false"><table class="table table-hover"><thead><tr><th>Ligne</th><th>Catégorie</th><th>Direction</th><th>Statut</th><th class="montant">Crédits</th><th class="montant">Engagé</th><th class="montant">Disponible</th></tr></thead><tbody>
        @forelse ($lignes as $l)
            @php $x = $parLigne[$l->id] ?? null; @endphp
            <tr><td><a href="{{ route('lignes-hors.show', $l->id) }}">{{ $l->code }} — {{ $l->libelle }}</a></td><td>{{ $l->categorie?->libelle }}</td><td>{{ $l->direction?->code ?? 'Toutes' }}</td>
                <td><x-statut :statut="$l->statut" :libelles="\App\Models\LigneBudgetaire::STATUTS_HORS" /></td>
                <td class="montant">@nombre($x['credit'] ?? '0')</td><td class="montant">@nombre($x['engage'] ?? '0')</td><td class="montant">@nombre($x['disponible'] ?? '0')</td></tr>
        @empty<tr><td colspan="8" class="text-muted">Aucune ligne hors PTBA pour cet exercice.</td></tr>@endforelse
    </tbody></table></x-carte>
</x-layouts.app>
