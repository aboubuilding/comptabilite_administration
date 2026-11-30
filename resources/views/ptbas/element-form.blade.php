<x-layouts.app titre="Ajouter une activité" :fil="['PTBA' => route('ptbas.index'), $ptba->code => route('ptbas.show', $ptba)]">
    <p class="text-muted"><i aria-hidden="true" class="bi bi-diagram-2"></i> Dans la composante <strong>{{ $parent->code }} — {{ $parent->libelle }}</strong></p>
    <form method="POST" action="{{ route('ptbas.elements.store', $ptba) }}" class="row g-3">
        @csrf
        <input type="hidden" name="type" value="activite">
        <input type="hidden" name="parent_id" value="{{ $parent->ptba_element_id }}">
        @include('ptbas.champs-element', ['noeud' => null])
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-plus-lg"></i> Ajouter</button>
            <a class="btn btn-outline-secondary" href="{{ route('ptbas.show', $ptba) }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
