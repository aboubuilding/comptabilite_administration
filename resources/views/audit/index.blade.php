<x-layouts.app titre="Journal d'audit">
    <x-filtres :reset="route('audit.index')">
        <x-champ nom="user_id" libelle="Utilisateur" :options="$utilisateurs" :valeur="request('user_id')" vide="Tous" col="col-md-2" />
        <x-champ nom="action" libelle="Action" :options="$actions" :valeur="request('action')" vide="Toutes" col="col-md-2" />
        <x-champ nom="objet_type" libelle="Donnée" :options="$types" :valeur="request('objet_type')" vide="Toutes" col="col-md-2" />
        <x-champ nom="q" libelle="Référence ou motif" :valeur="request('q')" col="col-md-2" />
        <x-champ nom="date_du" libelle="Du" type="date" :valeur="request('date_du')" col="col-md-2" />
        <x-champ nom="date_au" libelle="Au" type="date" :valeur="request('date_au')" col="col-md-2" />
    </x-filtres>
    <x-carte :corps="false">@include('audit.table')</x-carte>
    {{ $entrees->links() }}
</x-layouts.app>
