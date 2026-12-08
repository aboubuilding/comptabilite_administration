<x-layouts.app :titre="$ptba->exists ? 'Modifier '.$ptba->code : 'Nouveau PTBA'" :fil="['PTBA' => route('ptbas.index')]">
    @if (! $ptba->exists)<div class="alert alert-info small"><i aria-hidden="true" class="bi bi-info-circle"></i> Après l'enregistrement, ajoutez les <strong>composantes</strong>, puis les <strong>activités</strong> de chacune, leurs budgets et leurs résultats attendus.</div>@endif
    <form method="POST" action="{{ $ptba->exists ? route('ptbas.update', $ptba) : route('ptbas.store') }}" class="row g-3" data-ajax>
        @csrf @if ($ptba->exists) @method('PUT') @endif
        <x-groupe titre="Identification" icone="journal-richtext">
            <x-champ nom="code" libelle="Code" :valeur="$ptba->code" requis />
            <x-champ nom="intitule" libelle="Intitulé" :valeur="$ptba->intitule" requis />
        </x-groupe>
        <x-groupe titre="Rattachement" icone="diagram-2">
            <x-champ nom="exercice_id" libelle="Exercice" :options="$exercices" :valeur="$ptba->exercice_id" requis />
            <x-champ nom="direction_id" libelle="Direction responsable" :options="$directions" :valeur="$ptba->direction_id" requis />
            <x-champ nom="responsable_id" libelle="Responsable" :options="$utilisateurs" :valeur="$ptba->responsable_id" requis />
            <x-champ nom="projet_id" libelle="Projet PIP" :options="$projets" :valeur="$ptba->projet_id" vide="Aucun : PTBA hors projet"
                     aide="Un projet a au plus un PTBA par exercice ; leurs budgets ne dépassent pas son coût total." />
        </x-groupe>
        <x-groupe titre="Période et financement" icone="calendar-range">
            <x-champ nom="date_debut" libelle="Début de validité" type="date" :valeur="$ptba->date_debut" aide="Vide : début de l'exercice." />
            <x-champ nom="date_fin" libelle="Fin de validité" type="date" :valeur="$ptba->date_fin" aide="Vide : fin de l'exercice." />
            <x-champ nom="financement_partiel_autorise" libelle="Autoriser un financement partiel (écart « à rechercher »)" type="checkbox" :valeur="$ptba->financement_partiel_autorise" />
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ $ptba->exists ? route('ptbas.show', $ptba) : route('ptbas.index') }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
