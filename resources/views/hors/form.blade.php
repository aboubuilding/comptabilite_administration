<x-layouts.app titre="Nouvelle ligne hors PTBA" :fil="['Lignes hors PTBA' => route('lignes-hors.index')]">
    <form method="POST" action="{{ route('lignes-hors.store') }}" class="row g-3">
        @csrf
        @include('hors.champs')
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ route('lignes-hors.index') }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
