{{-- Activité : formulaire long, par groupes de deux champs par ligne. Les résultats attendus se gèrent sur sa fiche. --}}
@php $n = $noeud ?? null; @endphp
<x-groupe titre="Identification" icone="tag">
    <x-champ nom="code" libelle="Code" :valeur="$n?->code" requis />
    <x-champ nom="libelle" libelle="Intitulé" :valeur="$n?->libelle" requis />
    <x-champ nom="description" libelle="Description" type="textarea" :valeur="$n?->description" />
    <x-champ nom="ordre" libelle="Ordre d'affichage" type="number" min="0" :valeur="$n?->ordre ?? 0" />
</x-groupe>
<x-groupe titre="Planification et responsabilité" icone="calendar-range">
    <x-champ nom="date_debut" libelle="Début" type="date" :valeur="$n?->date_debut" />
    <x-champ nom="date_fin" libelle="Fin" type="date" :valeur="$n?->date_fin" />
    <x-champ nom="responsable_id" libelle="Responsable" :options="$utilisateurs" :valeur="$n?->responsable_id" />
    <x-champ nom="sans_cout" libelle="Activité sans coût" type="checkbox" :valeur="$n?->sans_cout" />
</x-groupe>
<x-groupe titre="Programme d'investissement public (PIP)" icone="diagram-3">
    <x-champ nom="inscrit_pip" libelle="Inscrite au PIP" type="checkbox" :valeur="$n?->inscrit_pip" />
    <x-champ nom="rubrique_pip_id" libelle="Rubrique PIP" :options="$rubriques" :valeur="$n?->rubrique_pip_id" />
</x-groupe>
