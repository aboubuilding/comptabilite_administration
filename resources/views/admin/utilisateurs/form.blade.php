<x-layouts.app :titre="$utilisateur->exists ? 'Modifier '.$utilisateur->name : 'Nouvel utilisateur'" :fil="['Utilisateurs' => route('admin.utilisateurs.index')]">
    <form method="POST" action="{{ $utilisateur->exists ? route('admin.utilisateurs.update', $utilisateur) : route('admin.utilisateurs.store') }}" class="row g-3" data-ajax>
        @csrf @if ($utilisateur->exists) @method('PUT') @endif
        <x-groupe titre="Compte" icone="person-badge">
            <x-champ nom="name" libelle="Nom complet" :valeur="$utilisateur->name" requis />
            <x-champ nom="email" libelle="Courriel" type="email" :valeur="$utilisateur->email" requis />
            <x-champ nom="password" libelle="Mot de passe" type="password" :requis="! $utilisateur->exists" :aide="$utilisateur->exists ? 'Laisser vide pour le conserver.' : '10 caractères, majuscules, minuscules et chiffres.'" autocomplete="new-password" />
            <x-champ nom="actif" libelle="Compte actif" type="checkbox" :valeur="$utilisateur->actif" />
        </x-groupe>
        <x-groupe titre="Affectation" icone="diagram-2">
            <x-champ nom="fonction" libelle="Fonction" :valeur="$utilisateur->fonction" />
            <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="$utilisateur->direction_id" />
            <x-champ nom="service_id" libelle="Service" :options="$services" :valeur="$utilisateur->service_id" />
        </x-groupe>
        <x-groupe titre="Profil" icone="key" aide="Administrateur : tout, dans l'organisation. Directeur : consultation seule. Comptable : consultation et saisie, sans les utilisateurs ni les paramètres.">
            <x-champ nom="role_id" libelle="Profil" :options="$roles" :valeur="$profil" requis />
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.utilisateurs.index') }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
