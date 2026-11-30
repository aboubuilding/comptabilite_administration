<x-layouts.app :titre="$tdr ? 'Modifier '.$tdr->reference : 'Nouveau TDR'" :fil="['TDR' => route('tdrs.index')]">
    @if (! $tdr && ! $activites)<div class="alert alert-warning">Aucune activité disponible : un TDR se rattache à une activité d'un PTBA en cours.</div>@endif
    <form method="POST" action="{{ $tdr ? route('tdrs.update', $tdr) : route('tdrs.store') }}" class="row g-3">
        @csrf @if ($tdr) @method('PUT') @endif
        <x-groupe titre="Identification" icone="file-earmark-richtext">
            @unless ($tdr)<x-champ nom="activite_element_id" libelle="Activité" :options="$activites" :valeur="$activiteChoisie" vide="— Choisir une activité —" requis />@endunless
            <x-champ nom="titre" libelle="Intitulé du TDR" :valeur="$tdr?->titre" requis />
            <x-champ nom="montant" libelle="Montant (FCFA)" type="montant" :valeur="$tdr?->montant" requis aide="Plafond des engagements rattachés à ce TDR." />
            <x-champ nom="responsable_id" libelle="Responsable" :options="$utilisateurs" :valeur="$tdr?->responsable_id" />
        </x-groupe>
        <x-groupe titre="Période" icone="calendar-range">
            <x-champ nom="date_debut" libelle="Début" type="date" :valeur="$tdr?->date_debut" />
            <x-champ nom="date_fin" libelle="Fin" type="date" :valeur="$tdr?->date_fin" />
        </x-groupe>
        <x-groupe titre="Contenu des termes de référence" icone="card-text">
            @foreach (\App\Models\Tdr::RUBRIQUES as $nom => $libelle)
                <x-champ :nom="$nom" :libelle="$libelle" type="textarea" rows="5" :valeur="$tdr?->{$nom}" />
            @endforeach
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer le TDR</button>
            <a class="btn btn-outline-secondary" href="{{ $tdr ? route('tdrs.show', $tdr) : route('tdrs.index') }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
