<x-layouts.app titre="Organisation">
    <form method="POST" action="{{ route('admin.organisation.update') }}" enctype="multipart/form-data" class="row g-3 mb-3" data-ajax>
        @csrf @method('PUT')
        <x-groupe titre="Identité" icone="building">
            <x-champ nom="nom" libelle="Nom" :valeur="$organisation->nom" requis />
            <x-champ nom="admin_principal_id" libelle="Administrateur principal" :options="$utilisateurs" :valeur="$organisation->admin_principal_id" requis />
            <x-champ nom="logo" libelle="Logo (PNG ou JPEG, 1 Mo)" type="file" accept=".png,.jpg,.jpeg" />
            <x-champ nom="afficher_publiquement" libelle="Autoriser l'affichage de notre nom sur la page publique" type="checkbox" :valeur="$organisation->afficher_publiquement" />
        </x-groupe>
        <x-groupe titre="Coordonnées" icone="geo-alt">
            <x-champ nom="adresse" libelle="Adresse" :valeur="$organisation->adresse" />
            <x-champ nom="telephone" libelle="Téléphone" :valeur="$organisation->telephone" />
            <x-champ nom="email" libelle="Courriel" type="email" :valeur="$organisation->email" />
        </x-groupe>
        <x-groupe titre="Marchés" icone="briefcase">
            <x-champ nom="modes_passation" libelle="Modes de passation des marchés (un par ligne)" type="textarea" :valeur="implode(PHP_EOL, $organisation->modesPassation())" rows="5" />
        </x-groupe>
        <div class="col-12"><button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button></div>
    </form>
</x-layouts.app>
