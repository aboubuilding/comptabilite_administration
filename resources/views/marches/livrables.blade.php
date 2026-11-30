<x-layouts.app titre="Livrables">
    <x-filtres :reset="route('livrables.index')"><x-champ nom="statut" libelle="Statut" :options="\App\Models\Livrable::STATUTS" :valeur="request('statut')" vide="Tous" col="col-md-3" /><x-champ nom="retard" libelle="En retard seulement" type="checkbox" :valeur="request('retard')" col="col-md-3" /></x-filtres>
    <x-carte :corps="false">@include('marches.table-livrables', ['livrables' => $livrables, 'avecMarche' => true])</x-carte>
    {{ $livrables->links() }}
</x-layouts.app>
