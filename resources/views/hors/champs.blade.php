<x-groupe titre="Ligne hors PTBA" icone="table">
    @if (! $ligne)<x-champ nom="exercice_id" libelle="Exercice" :options="$exercices" requis />@endif
    <x-champ nom="code" libelle="Code" :valeur="$ligne?->code" requis />
    <x-champ nom="libelle" libelle="Libellé" :valeur="$ligne?->libelle" requis />
    <x-champ nom="categorie_depense_id" libelle="Catégorie" :options="$categories" :valeur="$ligne?->categorie_depense_id" requis />
    <x-champ nom="direction_id" libelle="Direction bénéficiaire" :options="$directions" :valeur="$ligne?->direction_id" vide="Toutes les directions" />
</x-groupe>
<x-groupe titre="Crédits par source" icone="cash-stack">
    @foreach ($sources as $s)
        <x-champ :nom="'credits['.$s->id.']'" :libelle="$s->code.' — '.$s->libelle" type="montant" :valeur="$ligne ? ($vigueur[$s->id] ?? null) : null" />
    @endforeach
</x-groupe>
