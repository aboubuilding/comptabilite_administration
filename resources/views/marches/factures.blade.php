<x-layouts.app titre="Factures des marchés">
    <x-filtres :reset="route('factures.index')"><x-champ nom="q" libelle="Numéro" :valeur="request('q')" col="col-md-3" /></x-filtres>
    <x-carte :corps="false"><table class="table table-hover"><thead><tr><th>Numéro</th><th>Date</th><th>Marché</th><th>Fournisseur</th><th class="montant">Montant</th><th class="montant">Mandaté</th><th>État</th></tr></thead><tbody>
        @forelse ($factures as $f)<tr><td>{{ $f->numero }}</td><td>@date($f->date_facture)</td><td><a href="{{ route('marches.show', $f->marche) }}">{{ $f->marche->reference }}</a></td><td>{{ $f->marche->fournisseur->raison_sociale }}</td><td class="montant">@nombre($f->montant)</td><td class="montant">@nombre(\App\Support\Argent::somme($f->mandatements->filter(fn ($m) => in_array($m->statut->value, \App\Enums\StatutOperation::ACTIFS))->pluck('montant')))</td><td>{{ $f->statut === 'annulee' ? 'Annulée' : 'Enregistrée' }}</td></tr>
        @empty<tr><td colspan="7" class="text-muted">Aucune facture. Elles se saisissent depuis la fiche d'un marché.</td></tr>@endforelse
    </tbody></table></x-carte>
    {{ $factures->links() }}
</x-layouts.app>
