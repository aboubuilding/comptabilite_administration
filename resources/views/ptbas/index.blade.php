<x-layouts.app titre="Plans de travail et budgets annuels">
    <x-slot:actions>@can('ptba.saisir')<a class="btn btn-primary btn-sm" href="{{ route('ptbas.create') }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Nouveau PTBA</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('ptbas.index')">
        <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="request('exercice_id', $exerciceId)" :vide="false" col="col-md-2" />
        <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="request('direction_id')" vide="Toutes" col="col-md-3" />
        <x-champ nom="projet_id" libelle="Projet PIP" :options="$projets" :valeur="request('projet_id')" vide="Tous" col="col-md-2" />
        <x-champ nom="statut" libelle="Statut" :options="\App\Enums\StatutPtba::options()" :valeur="request('statut')" vide="Tous" col="col-md-2" />
    </x-filtres>
    <x-carte :corps="false">
        <table class="table table-hover align-middle" data-testid="liste-ptbas">
            <thead><tr><th>PTBA</th><th>Projet PIP</th><th>Direction</th><th>Exercice</th><th>Statut</th><th class="montant">Budget</th><th class="montant">Engagé</th><th class="montant">Décaissé</th><th></th></tr></thead>
            <tbody>
            @forelse ($ptbas as $p)
                @php $x = $execution[$p->id] ?? null; $v = $p->versions->firstWhere('id', $p->version_en_vigueur_id); @endphp
                <tr><td><a href="{{ route('ptbas.show', $p) }}" class="fw-bold">{{ $p->code }}</a><div class="small">{{ $p->intitule }}</div></td>
                    <td>@if ($p->projet)<a href="{{ route('projets.show', $p->projet) }}">{{ $p->projet->code }}</a>@else<span class="text-muted small">Hors projet</span>@endif</td>
                    <td>{{ $p->direction->code }}</td><td>{{ $p->exercice->annee }}</td>
                    <td><x-statut :statut="$p->statut" /></td>
                    <td class="montant">@nombre($v?->budget_total)</td>
                    <td class="montant">@if ($x)@nombre($x['engage'])<div class="small text-muted">@taux($x['taux_engagement'])</div>@else — @endif</td>
                    <td class="montant">@if ($x)@nombre($x['paye'])<div class="small text-muted">@taux($x['taux_decaissement'])</div>@else — @endif</td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('ptbas.show', $p) }}"><i aria-hidden="true" class="bi bi-folder2-open"></i> Ouvrir</a></td></tr>
            @empty
                <tr><td colspan="9" class="text-muted">Aucun PTBA pour ces critères.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
    {{ $ptbas->links() }}
</x-layouts.app>
