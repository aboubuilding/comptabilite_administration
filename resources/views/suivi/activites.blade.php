<x-layouts.app titre="Activités">
    <x-filtres :reset="route('activites')">
        <x-champ nom="ptba_id" libelle="PTBA" :options="$ptbas" :valeur="request('ptba_id')" vide="Tous" col="col-md-4" />
        <x-champ nom="retard" libelle="En retard seulement" type="checkbox" :valeur="request('retard')" col="col-md-3" />
    </x-filtres>
    <x-carte :corps="false">
        <table class="table table-hover" data-testid="liste-activites">
            <thead><tr><th>Activité</th><th>PTBA</th><th>Responsable</th><th>Période</th><th>Statut</th><th class="montant">Coût prévu</th><th class="montant">Taux physique</th></tr></thead>
            <tbody>
            @forelse ($lignes as $a)
                <tr><td><a href="{{ route('ptbas.elements.show', [$a['ptba'], $a['noeud']->ptba_element_id]) }}">{{ $a['noeud']->code }} — {{ $a['noeud']->libelle }}</a> @if ($a['en_retard'])<span class="badge text-bg-danger">En retard</span>@endif @if ($a['noeud']->non_planifiee)<span class="badge text-bg-info">Non planifiée</span>@endif</td>
                    <td>{{ $a['ptba']->code }}</td><td>{{ $a['noeud']->responsable?->name ?? '—' }}</td><td class="small">@date($a['noeud']->date_debut) → @date($a['noeud']->date_fin)</td>
                    <td>{{ \App\Models\ElementVersion::STATUTS_EXECUTION[$a['noeud']->statut_execution] }}</td><td class="montant">@nombre($a['cout'])</td><td class="montant">@taux($a['taux'])</td></tr>
            @empty
                <tr><td colspan="7" class="text-muted">Aucune activité.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
</x-layouts.app>
