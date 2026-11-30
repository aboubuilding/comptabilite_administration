<x-layouts.app :titre="$marche ? 'Modifier '.$marche->reference : 'Nouveau marché'" :fil="['Marchés' => route('marches.index')]">
    <form method="POST" action="{{ $marche ? route('marches.update', $marche) : route('marches.store') }}" class="row g-3">
        @csrf @if ($marche) @method('PUT') @endif
        <x-groupe titre="Objet et passation" icone="file-earmark-text">
            <x-champ nom="objet" libelle="Objet" :valeur="$marche?->objet" requis />
            <x-champ nom="type" libelle="Type" :options="\App\Models\Marche::TYPES" :valeur="$marche?->type" requis />
            <x-champ nom="mode_passation" libelle="Mode de passation" :options="$modes" :valeur="$marche?->mode_passation" requis />
            <x-champ nom="fournisseur_id" libelle="Titulaire (fournisseur)" :options="$fournisseurs" :valeur="$marche?->fournisseur_id" requis />
        </x-groupe>
        <x-groupe titre="Rattachement à une activité" icone="diagram-3">
            <x-champ nom="exercice_id" libelle="Exercice" :options="$exercices" :valeur="$marche?->exercice_id ?? $exerciceChoisi" requis />
            <x-champ nom="activite_element_id" libelle="Activité exécutée par ce marché" :options="$activites" :valeur="$marche?->activite_element_id ?? $activiteChoisie" vide="— Hors activité (ou selon la ligne) —" />
            <x-champ nom="ligne_budgetaire_id" libelle="Ligne budgétaire" :options="$lignes" :valeur="$marche?->ligne_budgetaire_id" vide="— Non précisée —" />
        </x-groupe>
        <x-groupe titre="Montant et calendrier" icone="calendar-range">
            <x-champ nom="montant" libelle="Montant initial (FCFA)" type="montant" :valeur="$marche?->montant" requis />
            <x-champ nom="date_signature" libelle="Signature" type="date" :valeur="$marche?->date_signature" />
            <x-champ nom="date_debut" libelle="Début" type="date" :valeur="$marche?->date_debut" />
            <x-champ nom="date_fin" libelle="Fin" type="date" :valeur="$marche?->date_fin" />
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ $marche ? route('marches.show', $marche) : route('marches.index') }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
