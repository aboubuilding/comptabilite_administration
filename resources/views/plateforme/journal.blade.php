<x-layouts.app titre="Journal de la plateforme">
    <x-filtres :reset="route('plateforme.journal')">
        <x-champ nom="organisation_id" libelle="Organisation" :options="$organisations" :valeur="request('organisation_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="user_id" libelle="Utilisateur" :options="$utilisateurs" :valeur="request('user_id')" vide="Tous" col="col-md-2" />
        <x-champ nom="action" libelle="Action" :options="$actions" :valeur="request('action')" vide="Toutes" col="col-md-2" />
        <x-champ nom="objet_type" libelle="Donnée" :options="$types" :valeur="request('objet_type')" vide="Toutes" col="col-md-2" />
        <x-champ nom="q" libelle="Référence, motif ou route" :valeur="request('q')" col="col-md-2" />
        <x-champ nom="administrateur_general" libelle="Administrateur général seulement" type="checkbox" :valeur="request()->boolean('administrateur_general')" col="col-md-2" />
        <x-champ nom="date_du" libelle="Du" type="date" :valeur="request('date_du')" col="col-md-2" />
        <x-champ nom="date_au" libelle="Au" type="date" :valeur="request('date_au')" col="col-md-2" />
    </x-filtres>
    <x-carte :corps="false">@include('audit.table', ['avecOrganisation' => true])</x-carte>
    {{ $entrees->links() }}
</x-layouts.app>
