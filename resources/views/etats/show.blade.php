<x-layouts.app :titre="$etat->titre" :fil="['États' => route('etats.index')]">
    @php $params = ['etat' => $cle] + \App\Services\Reporting\SituationService::url($filtres); @endphp
    <x-slot:actions>
        @can('reporting.exporter')
            <a class="btn btn-sm btn-primary" href="{{ route('etats.show', $params + ['format' => 'xlsx']) }}"><i aria-hidden="true" class="bi bi-file-earmark-excel"></i> Excel</a>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('etats.show', $params + ['format' => 'pdf']) }}"><i aria-hidden="true" class="bi bi-file-earmark-pdf"></i> PDF</a>
        @endcan
    </x-slot:actions>
    <p class="text-muted">{{ $etat->sousTitre }}</p>
    <x-carte :corps="false">@include('etats.table')</x-carte>
</x-layouts.app>
