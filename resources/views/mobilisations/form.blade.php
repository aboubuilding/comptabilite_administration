<x-layouts.app :titre="$m ? 'Modifier '.$m->reference : 'Nouvelle mobilisation'" :fil="['Mobilisations' => route('mobilisations.index')]">
    <form method="POST" action="{{ $m ? route('mobilisations.update', $m) : route('mobilisations.store') }}" class="row g-3">
        @csrf @if ($m) @method('PUT') @endif <input type="hidden" name="jeton" value="{{ $jeton }}">
        <x-groupe titre="Destination des fonds" icone="signpost">
            <x-champ nom="source_id" libelle="Source de financement" :options="$sources" :valeur="$m?->source_id" requis />
            <x-champ nom="ptba_id" libelle="PTBA destinataire" :options="$ptbas" :valeur="$m?->ptba_id" vide="Hors PTBA (préciser l'exercice)" />
            <x-champ nom="exercice_id" libelle="Exercice (pour le hors PTBA)" :options="$exercices" :valeur="$m?->exercice_id" />
        </x-groupe>
        <x-groupe titre="Fonds reçus" icone="box-arrow-in-down">
            <x-champ nom="date_mobilisation" libelle="Date" type="date" :valeur="$m?->date_mobilisation ?? today()" requis />
            <x-champ nom="montant" libelle="Montant (FCFA)" type="montant" :valeur="$m?->montant" requis />
            <x-champ nom="justificatif" libelle="Référence du justificatif" :valeur="$m?->justificatif" aide="Une pièce peut aussi être jointe sur la fiche." />
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ route('mobilisations.index') }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
