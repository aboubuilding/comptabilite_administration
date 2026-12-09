@use('App\Services\Reporting\SituationService')
<x-layouts.app titre="Suivi par activité et par source">
    <x-slot:actions>
        @can('reporting.exporter')
            <a class="btn btn-sm btn-primary" href="{{ route('etats.show', ['etat' => 'suivi-activite-source', 'format' => 'xlsx'] + SituationService::url($filtres)) }}"><i aria-hidden="true" class="bi bi-file-earmark-excel"></i> Excel</a>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('etats.show', ['etat' => 'suivi-activite-source', 'format' => 'pdf'] + SituationService::url($filtres)) }}"><i aria-hidden="true" class="bi bi-file-earmark-pdf"></i> PDF</a>
        @endcan
    </x-slot:actions>
    <x-filtres-situation :filtres="$filtres" :exercices="$exercices" :directions="$directions" :ptbas="$ptbas" :sources="$sources" :bailleurs="$bailleurs" :reset="route('situation.croise')" />
    @include('reporting._onglets')
    @php $c = $croise; $cols = ['credit' => 'Crédits', 'engage' => 'Engagé', 'paye' => 'Décaissé', 'disponible' => 'Disponible']; @endphp
    <x-carte :corps="false">
        <table class="table table-sm table-hover" data-testid="croise">
            <thead>
                <tr><th rowspan="2">Activité</th>@foreach ($c['sources'] as $s)<th colspan="4" class="text-center">{{ $s->code }}</th>@endforeach<th colspan="5" class="text-center">Toutes sources</th></tr>
                <tr>@foreach ($c['sources'] as $s)@foreach ($cols as $libelle)<th class="montant">{{ $libelle }}</th>@endforeach @endforeach
                    @foreach (['Crédits', 'Engagé', 'Ordonnancé', 'Décaissé', 'Disponible'] as $libelle)<th class="montant">{{ $libelle }}</th>@endforeach</tr>
            </thead>
            <tbody>
            @forelse ($c['lignes'] as $r)
                <tr><td>@if ($r['filtre'])<a href="{{ route('situation', SituationService::url($filtres, $r['filtre'] + ['par' => 'source'])) }}">{{ $r['libelle'] }}</a>@else{{ $r['libelle'] }}@endif</td>
                    @foreach ($c['sources'] as $s)@foreach ($cols as $m => $libelle)<td class="montant"><x-montant-detail :mesure="$m" :valeur="$r['par_source'][$s->id][$m]" :filtres="$filtres" :extra="$r['filtre'] + ['source_id' => $s->id]" /></td>@endforeach @endforeach
                    @foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $m)<td class="montant"><x-montant-detail :mesure="$m" :valeur="$r['totaux'][$m]" :filtres="$filtres" :extra="$r['filtre']" /></td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ 6 + 4 * $c['sources']->count() }}" class="text-muted">Aucune donnée pour ces filtres.</td></tr>
            @endforelse
            <tr class="total"><td>TOTAL</td>
                @foreach ($c['sources'] as $s)@foreach ($cols as $m => $libelle)<td class="montant">@nombre($c['par_source'][$s->id][$m])</td>@endforeach @endforeach
                @foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $m)<td class="montant" data-testid="total-{{ $m }}">@nombre($c['totaux'][$m])</td>@endforeach</tr>
            </tbody>
        </table>
    </x-carte>
    <p class="small text-muted">Cliquez sur un montant pour voir les saisies qui le composent. Les taux se lisent sur la page « Situation » : ils sont calculés sur les montants cumulés.</p>
</x-layouts.app>
