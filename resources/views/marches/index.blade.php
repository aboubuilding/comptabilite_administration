<x-layouts.app titre="Marchés, contrats et bons de commande">
    <x-slot:actions>@can('marches.gerer')<a class="btn btn-primary btn-sm" href="{{ route('marches.create') }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Nouveau marché</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('marches.index')">
        <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="request('exercice_id', $exerciceId)" :vide="false" col="col-md-2" />
        <x-champ nom="statut" libelle="Statut" :options="\App\Models\Marche::STATUTS" :valeur="request('statut')" vide="Tous" col="col-md-3" />
        <x-champ nom="q" libelle="Référence, objet, titulaire" :valeur="request('q')" col="col-md-4" />
    </x-filtres>
    <x-carte :corps="false"><table class="table table-hover" data-testid="liste-marches"><thead><tr><th>Référence</th><th>Objet</th><th>Titulaire</th><th>Type / passation</th><th class="montant">Montant et avenants</th><th style="min-width: 320px">Exécution</th><th>Livrables</th><th>Statut</th></tr></thead><tbody>
        @forelse ($marches as $m)<tr><td><a href="{{ route('marches.show', $m) }}" class="fw-bold">{{ $m->reference }}</a></td><td>{{ $m->objet }}</td><td>{{ $m->fournisseur->raison_sociale }}</td><td class="small">{{ \App\Models\Marche::TYPES[$m->type] }}<div class="text-muted">{{ $m->mode_passation }}</div></td><td class="montant">@nombre(\App\Support\Argent::plus($m->montant, \App\Support\Argent::somme($m->avenants->pluck('montant'))))</td><td><x-avancement :base="\App\Support\Argent::plus($m->montant, \App\Support\Argent::somme($m->avenants->pluck('montant')))" :engage="$suivi[$m->id]['engage']" :mandate="$suivi[$m->id]['mandate']" :paye="$suivi[$m->id]['paye']" compact /></td><td>{{ $m->livrables->where('statut', 'remis')->count() }} / {{ $m->livrables->count() }}</td><td><x-statut :statut="$m->statut" :libelles="\App\Models\Marche::STATUTS" /></td></tr>
        @empty<tr><td colspan="8" class="text-muted">Aucun marché.</td></tr>@endforelse
    </tbody></table></x-carte>
    {{ $marches->links() }}
</x-layouts.app>
