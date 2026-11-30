<x-layouts.public titre="Créer une organisation">
    <div class="page-centree"><div class="carte" style="max-width:820px;width:100%"><div class="carte-corps p-4">
        <h1 class="h4">{{ $type === 'demonstration' ? 'Demander une démonstration' : 'Créer une organisation' }}</h1>
        <p class="text-muted small">Votre demande est examinée par l'administrateur de la plateforme avant activation.</p>
        <x-messages />
        <form method="POST" action="{{ route('inscription') }}" class="row g-3">
            @csrf
        <x-groupe titre="Organisation" icone="building">
            <x-champ nom="type_demande" libelle="Type de demande" :options="['inscription' => 'Inscription', 'demonstration' => 'Démonstration']" :valeur="$type" :vide="false" />
            <x-champ nom="sigle" libelle="Sigle" requis maxlength="30" />
            <x-champ nom="nom" libelle="Nom de l'organisation" requis />
            <x-champ nom="adresse" libelle="Adresse" />
            <x-champ nom="telephone" libelle="Téléphone" />
            <x-champ nom="email_organisation" libelle="Courriel de l'organisation" type="email" />
        </x-groupe>
        <x-groupe titre="Administrateur principal" icone="person-badge">
            <x-champ nom="admin_nom" libelle="Nom complet" requis />
            <x-champ nom="admin_email" libelle="Courriel de connexion" type="email" requis />
            <x-champ nom="password" libelle="Mot de passe" type="password" requis aide="10 caractères au moins, avec majuscules, minuscules et chiffres." />
            <x-champ nom="password_confirmation" libelle="Confirmation du mot de passe" type="password" requis />
        </x-groupe>
        <x-groupe titre="Votre message" icone="chat-left-text">
            <x-champ nom="message" libelle="Message" type="textarea" />
        </x-groupe>
            <div class="col-12 d-flex gap-2"><button class="btn btn-primary"><i aria-hidden="true" class="bi bi-send"></i> Envoyer la demande</button><a class="btn btn-outline-secondary" href="{{ route('accueil') }}"><i aria-hidden="true" class="bi bi-arrow-left"></i> Retour</a></div>
        </form>
    </div></div></div>
</x-layouts.public>
