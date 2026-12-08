<x-layouts.app :titre="$projet->exists ? 'Modifier '.$projet->code : 'Nouveau projet PIP'" :fil="['Projets PIP' => route('projets.index')]">
    <form method="POST" action="{{ $projet->exists ? route('projets.update', $projet) : route('projets.store') }}" class="row g-3" data-ajax>
        @csrf @if ($projet->exists) @method('PUT') @endif
        <x-groupe titre="Identification" icone="kanban">
            <x-champ nom="code" libelle="Code" :valeur="$projet->code" requis />
            <x-champ nom="intitule" libelle="Intitulé" :valeur="$projet->intitule" requis />
            <x-champ nom="description" libelle="Description" type="textarea" :valeur="$projet->description" col="col-12" />
        </x-groupe>
        <x-groupe titre="Rattachement" icone="diagram-2">
            <x-champ nom="rubrique_pip_id" libelle="Rubrique PIP" :options="$rubriques" :valeur="$projet->rubrique_pip_id" vide="Aucune" />
            <x-champ nom="direction_id" libelle="Direction responsable" :options="$directions" :valeur="$projet->direction_id" vide="Aucune" />
        </x-groupe>
        <x-groupe titre="Période et coût" icone="calendar-range">
            <x-champ nom="date_debut" libelle="Début" type="date" :valeur="$projet->date_debut" requis />
            <x-champ nom="date_fin" libelle="Fin" type="date" :valeur="$projet->date_fin" requis />
            <x-champ nom="cout_total" libelle="Coût total (FCFA)" type="montant" :valeur="$projet->cout_total" requis
                     aide="La somme des budgets des PTBA rattachés ne peut pas le dépasser." />
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ $projet->exists ? route('projets.show', $projet) : route('projets.index') }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
