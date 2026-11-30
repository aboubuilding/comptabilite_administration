<x-layouts.app titre="Mobilisations de fonds">
    <x-slot:actions>@can('mobilisations.saisir')<a class="btn btn-primary btn-sm" href="{{ route('mobilisations.create') }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Nouvelle mobilisation</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('mobilisations.index')">
        <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="request('exercice_id', $exerciceId)" :vide="false" col="col-md-2" />
        <x-champ nom="source_id" libelle="Source" :options="$sources" :valeur="request('source_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="statut" libelle="Statut" :options="\App\Enums\StatutOperation::options()" :valeur="request('statut')" vide="Tous" col="col-md-2" />
    </x-filtres>
    <p class="small">Total mobilisé (hors annulés) : <strong>@montant($total)</strong></p>
    <x-carte :corps="false"><table class="table table-hover"><thead><tr><th>Référence</th><th>Date</th><th>Source</th><th>Portée</th><th>Justificatif</th><th class="montant">Montant</th><th>Statut</th></tr></thead><tbody>
        @forelse ($mobilisations as $m)<tr><td><a href="{{ route('mobilisations.show', $m) }}">{{ $m->reference }}</a></td><td>@date($m->date_mobilisation)</td><td>{{ $m->source->code }}</td><td>{{ $m->ptba?->code ?? 'Hors PTBA '.$m->exercice->annee }}</td><td>{{ $m->justificatif }}</td><td class="montant">@nombre($m->montant)</td><td><x-statut :statut="$m->statut" /></td></tr>@empty<tr><td colspan="7" class="text-muted">Aucune mobilisation.</td></tr>@endforelse
    </tbody></table></x-carte>
    {{ $mobilisations->links() }}
</x-layouts.app>
