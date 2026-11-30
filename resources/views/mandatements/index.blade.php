<x-layouts.app titre="Mandatements">
    <x-slot:actions>@can('mandatements.saisir')<a class="btn btn-primary btn-sm" href="{{ route('mandatements.create') }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Nouveau mandat</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('mandatements.index')">
        <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="request('exercice_id', $exerciceId)" :vide="false" col="col-md-2" />
        <x-champ nom="statut" libelle="Statut" :options="\App\Enums\StatutOperation::options()" :valeur="request('statut')" vide="Tous" col="col-md-2" />
        <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="request('direction_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="source_id" libelle="Source" :options="$sources" :valeur="request('source_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="a_payer" libelle="Restant à payer" type="checkbox" :valeur="request('a_payer')" col="col-md-2" />
        <x-champ nom="q" libelle="Recherche" :valeur="request('q')" col="col-md-2" />
    </x-filtres>
    <p class="small">Total de la sélection (hors annulés) : <strong>@montant($total)</strong></p>
    <x-carte :corps="false">
        <table class="table table-hover" data-testid="liste-mandats">
            <thead><tr><th>Référence</th><th>Date</th><th>Engagement</th><th>Bénéficiaire</th><th>Source</th><th class="montant">Montant</th><th>Statut</th></tr></thead>
            <tbody>
            @forelse ($mandats as $m)
                <tr><td><a href="{{ route('mandatements.show', $m) }}" class="fw-bold">{{ $m->reference }}</a></td><td>@date($m->date_mandat)</td><td><a href="{{ route('engagements.show', $m->engagement_id) }}">{{ $m->engagement->reference }}</a></td><td>{{ $m->beneficiaire }}</td><td>{{ $m->engagement->source->code }}</td><td class="montant">@nombre($m->montant)</td><td><x-statut :statut="$m->statut" /></td></tr>
            @empty
                <tr><td colspan="7" class="text-muted">Aucun mandat pour ces critères.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
    {{ $mandats->links() }}
</x-layouts.app>
