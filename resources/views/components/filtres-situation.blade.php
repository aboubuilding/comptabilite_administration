@props(['filtres', 'exercices', 'directions', 'ptbas', 'sources', 'bailleurs', 'reset' => url()->current()])
<x-filtres :reset="$reset">
    <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="$filtres['exercice_id'] ?? 'tous'" :vide="false" col="col-6 col-md-2" id="f-exercice" />
    <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="$filtres['direction_id']" vide="Toutes" col="col-6 col-md-2" id="f-direction" />
    <x-champ nom="ptba_id" libelle="PTBA" :options="$ptbas" :valeur="$filtres['ptba_id']" vide="Tous" col="col-6 col-md-2" id="f-ptba" />
    <x-champ nom="source_id" libelle="Source" :options="$sources" :valeur="$filtres['source_id']" vide="Toutes" col="col-6 col-md-2" id="f-source" />
    <x-champ nom="bailleur_id" libelle="Bailleur" :options="$bailleurs" :valeur="$filtres['bailleur_id']" vide="Tous" col="col-6 col-md-2" id="f-bailleur" />
    <x-champ nom="rattachement" libelle="Rattachement PTBA" :options="['ptba' => 'Rattaché à un PTBA', 'hors_ptba' => 'Hors PTBA']" :valeur="$filtres['rattachement']" vide="Tous" col="col-6 col-md-2" id="f-rattachement" />
    <x-champ nom="pip" libelle="PIP (opérations)" :options="['oui' => 'Inscrites au PIP', 'non' => 'Hors PIP']" :valeur="$filtres['pip']" vide="Toutes" col="col-6 col-md-2" id="f-pip" />
    <x-champ nom="date_du" libelle="Opérations du" type="date" :valeur="$filtres['date_du']" col="col-6 col-md-2" id="f-du" />
    <x-champ nom="date_au" libelle="au" type="date" :valeur="$filtres['date_au']" col="col-6 col-md-2" id="f-au" />
    @if ($filtres['element_id'])<input type="hidden" name="element_id" value="{{ $filtres['element_id'] }}">@endif
    {{ $slot }}
</x-filtres>
@if ($filtres['pip'])<div class="alert alert-light border small">L'inscription au PIP qualifie les opérations, non les crédits : les montants d'opérations sont filtrés, les crédits et le disponible restent ceux des lignes.</div>@endif
