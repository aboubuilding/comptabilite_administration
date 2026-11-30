<x-layouts.app :titre="$ligne ? 'Ligne '.$ligne->code : 'Nouvelle ligne budgétaire'" :fil="['PTBA' => route('ptbas.index'), $ptba->code => route('ptbas.show', [$ptba, 'version' => $version->id])]">
    @if ($elements->isEmpty())<div class="alert alert-warning">Ajoutez d'abord une activité : le budget se saisit au niveau des activités.</div>@endif
    <form method="POST" action="{{ $ligne ? route('ptbas.lignes.update', [$ptba, $ligne]) : route('ptbas.lignes.store', $ptba) }}" class="row g-3">
        @csrf @if ($ligne) @method('PUT') @endif
        <x-groupe titre="Ligne budgétaire de l'activité" icone="calculator">
            <x-champ nom="ptba_element_id" libelle="Activité" :options="$elements" :valeur="$ligne?->ptba_element_id ?? $activiteChoisie" vide="— Choisir une activité —" requis />
            <x-champ nom="code" libelle="Code" :valeur="$ligne?->code" requis />
            <x-champ nom="libelle" libelle="Libellé" :valeur="$ligne?->libelle" requis />
            <x-champ nom="cout_prevu" libelle="Coût prévu (FCFA)" type="montant" :valeur="$cout" requis />
        </x-groupe>
        <x-groupe titre="Crédits financés par source" icone="cash-stack">
            @foreach ($sources as $s)
                <x-champ :nom="'credits['.$s->id.']'" :libelle="$s->code.' — '.$s->libelle" type="montant" :valeur="$credits[$s->id] ?? null" />
            @endforeach
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer la ligne</button>
            <a class="btn btn-outline-secondary" href="{{ route('ptbas.show', [$ptba, 'version' => $version->id]) }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
