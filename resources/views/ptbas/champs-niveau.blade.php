{{-- Composante : formulaire court, en fenêtre modale. --}}
<x-champ nom="code" libelle="Code" :valeur="$n?->code" requis />
<x-champ nom="libelle" libelle="Intitulé" :valeur="$n?->libelle" requis />
@if (! $n)<x-champ nom="budget" libelle="Budget de la composante (FCFA)" type="montant" />@endif
<x-champ nom="description" libelle="Description" type="textarea" :valeur="$n?->description" />
@if ($n)<x-champ nom="ordre" libelle="Ordre d'affichage" type="number" min="0" :valeur="$n->ordre" />@endif
