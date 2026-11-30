<x-layouts.app titre="Organisation">
    <form method="POST" action="{{ route('admin.organisation.update') }}" enctype="multipart/form-data" class="row g-3 mb-3">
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
    @can('assistance.gerer')
        <x-carte titre="Accès d'assistance de la plateforme">
            <x-slot:actions><x-bouton-modale cible="accorder-assistance" icone="life-preserver" classe="btn btn-sm btn-outline-primary">Autoriser un accès</x-bouton-modale></x-slot:actions>
            <p class="small text-muted">Autorise temporairement le Super Administrateur à consulter vos données, sans pouvoir rien modifier.</p>
            @foreach ($acces as $a)
                <div class="d-flex justify-content-between border-top pt-2 mt-2 small">
                    <span>{{ $a->motif }} — par {{ $a->accordePar->name }}, jusqu'au {{ $a->expire_le->format('d/m/Y H:i') }} · {{ $a->actif() ? 'en cours' : 'terminé' }}</span>
                    @if ($a->actif())<form method="POST" action="{{ route('admin.assistance.revoquer', $a->id) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i aria-hidden="true" class="bi bi-slash-circle"></i> Révoquer</button></form>@endif
                </div>
            @endforeach
        </x-carte>
        <x-modale modale-id="accorder-assistance" titre="Autoriser un accès d'assistance" icone="life-preserver" :action="route('admin.assistance.accorder')" bouton="Autoriser" confirmer="Autoriser la consultation de vos données ?">
            <x-champ nom="motif" libelle="Motif" requis />
            <x-champ nom="heures" libelle="Durée (heures, 72 au plus)" type="number" min="1" max="72" valeur="4" requis />
        </x-modale>
    @endcan
</x-layouts.app>
