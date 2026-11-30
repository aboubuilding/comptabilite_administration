<x-layouts.app :titre="($element ? 'Modifier — ' : 'Ajouter — ').$def['titre']" :fil="[$def['titre'] => route('referentiels.index', $ref)]">
    <form method="POST" action="{{ $element ? route('referentiels.update', [$ref, $element->id]) : route('referentiels.store', $ref) }}" class="row g-3">
        @csrf @if ($element) @method('PUT') @endif
        <x-groupe :titre="$def['titre']" icone="card-list">
            @include('referentiels.champs')
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ route('referentiels.index', $ref) }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
