<x-layouts.app titre="Projets PIP">
    <x-slot:actions>@can('create', \App\Models\Projet::class)<a class="btn btn-primary btn-sm" href="{{ route('projets.create') }}" data-testid="nouveau-projet"><i aria-hidden="true" class="bi bi-plus-lg"></i> Nouveau projet</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('projets.index')">
        <x-champ nom="q" libelle="Code ou intitulé" :valeur="request('q')" col="col-md-3" />
        <x-champ nom="rubrique_pip_id" libelle="Rubrique PIP" :options="$rubriques" :valeur="request('rubrique_pip_id')" vide="Toutes" col="col-md-3" />
        <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="request('direction_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="statut" libelle="Statut" :options="\App\Models\Projet::STATUTS" :valeur="request('statut')" vide="Tous" col="col-md-2" />
    </x-filtres>
    <x-carte :corps="false">
        <table class="table table-hover align-middle" data-testid="liste-projets">
            <thead><tr><th>Projet</th><th>Rubrique PIP</th><th>Direction</th><th>Période</th><th class="montant">Coût total</th><th class="text-center">PTBA</th><th class="montant">Budget programmé</th><th class="montant">Budget {{ $exercice?->annee ?? 'de l\'exercice' }}</th><th>Statut</th><th></th></tr></thead>
            <tbody>
            @forelse ($projets as $p)
                @php $b = $budgets[$p->id] ?? null; @endphp
                <tr><td><a href="{{ route('projets.show', $p) }}" class="fw-bold">{{ $p->code }}</a><div class="small">{{ $p->intitule }}</div></td>
                    <td class="small">{{ $p->rubrique?->code ?? '—' }}</td>
                    <td class="small">{{ $p->direction?->code ?? '—' }}</td>
                    <td class="small">@date($p->date_debut) → @date($p->date_fin)</td>
                    <td class="montant">@nombre($p->cout_total)</td>
                    <td class="text-center">{{ $p->ptbas_count }}</td>
                    <td class="montant">@nombre($b?->programme ?? '0')</td>
                    <td class="montant">@nombre($b?->exercice ?? '0')</td>
                    <td><x-statut :statut="$p->statut" :libelles="\App\Models\Projet::STATUTS" /></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('projets.show', $p) }}"><i aria-hidden="true" class="bi bi-folder2-open"></i> Ouvrir</a></td></tr>
            @empty
                <tr><td colspan="10" class="text-muted">Aucun projet pour ces critères.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
    {{ $projets->links() }}
</x-layouts.app>
