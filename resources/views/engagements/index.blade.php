<x-layouts.app :titre="$hors ? 'Dépenses hors PTBA' : 'Engagements'">
    <x-slot:actions>@can('engagements.saisir')<a class="btn btn-primary btn-sm" href="{{ route('engagements.create', $hors ? ['rattachement' => 'hors_ptba'] : []) }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> {{ $hors ? 'Nouvelle dépense hors PTBA' : 'Nouvel engagement' }}</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('engagements.index', $hors ? ['rattachement' => 'hors_ptba'] : [])">
        <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="request('exercice_id', $exerciceId)" :vide="false" col="col-md-2" />
        <x-champ nom="rattachement" libelle="Rattachement PTBA" :options="['ptba' => 'Rattaché à un PTBA', 'hors_ptba' => 'Hors PTBA']" :valeur="request('rattachement')" vide="Tous" col="col-md-2" />
        <x-champ nom="pip" libelle="Inscription au PIP" :options="['oui' => 'Inscrit au PIP', 'non' => 'Hors PIP']" :valeur="request('pip')" vide="Tous" col="col-md-2" />
        <x-champ nom="statut" libelle="Statut" :options="\App\Enums\StatutOperation::options()" :valeur="request('statut')" vide="Tous" col="col-md-2" />
        <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="request('direction_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="ptba_id" libelle="PTBA" :options="$ptbas" :valeur="request('ptba_id')" vide="Tous" col="col-md-2" />
        <x-champ nom="source_id" libelle="Source" :options="$sources" :valeur="request('source_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="q" libelle="Recherche" :valeur="request('q')" col="col-md-3" />
    </x-filtres>
    <p class="small">Total de la sélection (hors annulés) : <strong data-testid="total-valide">@montant($total)</strong></p>
    <x-carte :corps="false">
        <table class="table table-hover align-middle" data-testid="liste-engagements">
            <thead><tr><th>Référence</th><th>Date</th><th>{{ $hors ? 'Catégorie' : 'Imputation' }}</th><th>Objet / bénéficiaire</th><th>Source</th><th>PIP</th><th class="montant">Montant</th><th>Statut</th></tr></thead>
            <tbody>
            @forelse ($engagements as $e)
                <tr><td><a href="{{ route('engagements.show', $e) }}" class="fw-bold">{{ $e->reference }}</a></td><td>@date($e->date_engagement)</td>
                    <td class="small">{{ $e->ptba?->code ?? $e->categorie?->libelle }}<div class="text-muted">{{ $e->ligne->code }} · {{ $e->direction?->code }}</div></td>
                    <td>{{ $e->objet }}<div class="small text-muted">{{ $e->beneficiaire }}</div></td><td>{{ $e->source->code }}</td><td>{{ $e->inscrit_pip ? 'Oui' : 'Non' }}</td>
                    <td class="montant">@nombre($e->montant)</td><td><x-statut :statut="$e->statut" /></td></tr>
            @empty
                <tr><td colspan="8" class="text-muted">Aucun engagement pour ces critères.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
    {{ $engagements->links() }}
</x-layouts.app>
