<x-layouts.app titre="Parcours d'une dépense">
    <x-filtres :reset="route('audit.parcours')"><x-champ nom="q" libelle="Référence (engagement, mandat, paiement, transaction), objet ou bénéficiaire" :valeur="request('q')" col="col-md-8" /></x-filtres>
    <x-carte :corps="false"><table class="table table-hover"><thead><tr><th>Engagement</th><th>Objet</th><th>Rattachement</th><th>Source</th><th class="montant">Montant</th><th>Statut</th></tr></thead><tbody>
        @forelse ($engagements as $e)<tr><td><a href="{{ route('audit.dossier', $e) }}">{{ $e->reference }}</a></td><td>{{ $e->objet }}</td><td>{{ $e->ptba?->code ?? 'Hors PTBA' }}</td><td>{{ $e->source->code }}</td><td class="montant">@nombre($e->montant)</td><td><x-statut :statut="$e->statut" /></td></tr>@empty<tr><td colspan="6" class="text-muted">Aucun dossier.</td></tr>@endforelse
    </tbody></table></x-carte>
    {{ $engagements->links() }}
</x-layouts.app>
