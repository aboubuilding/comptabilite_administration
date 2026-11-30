<x-layouts.app titre="Décaissements">
    <x-slot:actions>@can('decaissements.saisir')<a class="btn btn-primary btn-sm" href="{{ route('decaissements.create') }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Nouveau paiement</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('decaissements.index')">
        <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="request('exercice_id', $exerciceId)" :vide="false" col="col-md-2" />
        <x-champ nom="statut" libelle="Statut" :options="\App\Enums\StatutOperation::options()" :valeur="request('statut')" vide="Tous" col="col-md-2" />
        <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="request('direction_id')" vide="Toutes" col="col-md-3" />
        <x-champ nom="source_id" libelle="Source" :options="$sources" :valeur="request('source_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="q" libelle="Référence, transaction" :valeur="request('q')" col="col-md-2" />
    </x-filtres>
    <p class="small">Total de la sélection (hors annulés) : <strong>@montant($total)</strong></p>
    <x-carte :corps="false">
        <table class="table table-hover" data-testid="liste-paiements">
            <thead><tr><th>Référence</th><th>Date</th><th>Mandat</th><th>Bénéficiaire</th><th>Mode / transaction</th><th>Source</th><th class="montant">Montant</th><th>Statut</th></tr></thead>
            <tbody>
            @forelse ($paiements as $p)
                <tr><td><a href="{{ route('decaissements.show', $p) }}" class="fw-bold">{{ $p->reference }}</a></td><td>@date($p->date_paiement)</td><td>{{ $p->mandatement->reference }}</td><td>{{ $p->beneficiaire }}</td><td class="small">{{ \App\Models\Decaissement::MODES[$p->mode_paiement] }} · {{ $p->reference_transaction }}</td><td>{{ $p->mandatement->engagement->source->code }}</td><td class="montant">@nombre($p->montant)</td><td><x-statut :statut="$p->statut" /></td></tr>
            @empty
                <tr><td colspan="8" class="text-muted">Aucun paiement pour ces critères.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
    {{ $paiements->links() }}
</x-layouts.app>
