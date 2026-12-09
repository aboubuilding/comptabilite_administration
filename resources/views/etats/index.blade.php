<x-layouts.app titre="États et exports">
    <x-carte titre="Générer un état">
        @foreach ($themes as $theme => $cles)
        @php $etats = collect($cles)->filter(fn ($c) => isset($catalogue[$c])); @endphp
        @if ($etats->isNotEmpty())
        <h3 class="h6 text-uppercase text-muted mt-3" data-testid="theme-{{ \Illuminate\Support\Str::slug($theme) }}">{{ $theme }}</h3>
        <div class="row g-3">
            @foreach ($etats->mapWithKeys(fn ($c) => [$c => $catalogue[$c]]) as $cle => [$libelle, $permission, $exigePtba])
                <div class="col-md-6 col-xl-4"><form method="GET" action="{{ route('etats.show', $cle) }}" class="border rounded p-3 h-100 d-flex flex-column gap-2">
                    <strong>{{ $libelle }}</strong>
                    @if ($exigePtba)
                        <select class="form-select form-select-sm" name="ptba_id" required aria-label="PTBA pour {{ $libelle }}"><option value="">— PTBA —</option>@foreach ($ptbas as $id => $code)<option value="{{ $id }}">{{ $code }}</option>@endforeach</select>
                    @else
                        <div class="d-flex gap-2"><select class="form-select form-select-sm" name="exercice_id" aria-label="Exercice pour {{ $libelle }}"><option value="tous">Tous les exercices</option>@foreach ($exercices as $id => $a)<option value="{{ $id }}" @selected($id === \App\Http\Controllers\Controller::exerciceActif()?->id)>{{ $a }}</option>@endforeach</select>
                        <select class="form-select form-select-sm" name="direction_id" aria-label="Direction pour {{ $libelle }}"><option value="">Toutes directions</option>@foreach ($directions as $id => $d)<option value="{{ $id }}">{{ $d }}</option>@endforeach</select></div>
                    @endif
                    <button class="btn btn-sm btn-outline-primary mt-auto"><i aria-hidden="true" class="bi bi-eye"></i> Afficher</button>
                </form></div>
            @endforeach
        </div>
        @endif
        @endforeach
    </x-carte>
</x-layouts.app>
