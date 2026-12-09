@use('App\Services\Reporting\SituationService')
@use('App\Services\Reporting\SuiviService')
<x-layouts.app titre="Consolidation">
    <x-slot:actions>
        @can('reporting.exporter')
            <a class="btn btn-sm btn-primary" href="{{ route('etats.show', ['etat' => 'consolidation', 'format' => 'xlsx'] + SituationService::url($filtres)) }}"><i aria-hidden="true" class="bi bi-file-earmark-excel"></i> Excel</a>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('etats.show', ['etat' => 'consolidation', 'format' => 'pdf'] + SituationService::url($filtres)) }}"><i aria-hidden="true" class="bi bi-file-earmark-pdf"></i> PDF</a>
        @endcan
    </x-slot:actions>
    <x-filtres-situation :filtres="$filtres" :exercices="$exercices" :directions="$directions" :ptbas="$ptbas" :sources="$sources" :bailleurs="$bailleurs" :reset="route('situation.consolidation')" />
    @include('reporting._onglets')
    @php $types = ['ptba' => 'PTBA', 'hors' => 'Hors PTBA', 'composante' => 'Composante', 'activite' => 'Activité', 'propre' => '']; @endphp
    <x-carte :corps="false">
        <table class="table table-sm table-hover" data-testid="consolidation">
            <thead><tr><th>Intitulé</th><th>Niveau</th><th class="montant">Crédits</th><th class="montant">Engagé</th><th class="montant">Ordonnancé</th><th class="montant">Décaissé</th><th class="montant">Disponible</th><th class="montant">Tx eng.</th><th class="montant">Tx ordo.</th><th class="montant">Tx décais.</th></tr></thead>
            <tbody>
            @forelse ($arbre as $n)
                <tr data-noeud="{{ $n['cle'] }}" @if ($n['parent']) data-parent="{{ $n['parent'] }}" @endif data-niveau="{{ $n['niveau'] }}">
                    <td style="padding-left: {{ 0.5 + $n['niveau'] * 1.5 }}rem">
                        @if ($n['a_enfants'])<button type="button" class="btn btn-sm btn-link p-0 me-1" data-bascule="{{ $n['cle'] }}" aria-expanded="true" aria-label="Replier ou déplier"><i aria-hidden="true" class="bi bi-chevron-down"></i></button>@endif
                        @if ($n['filtre'])<a href="{{ route('situation', SituationService::url($filtres, $n['filtre'] + ['par' => 'source'])) }}">{{ $n['libelle'] }}</a>@else{{ $n['libelle'] }}@endif</td>
                    <td class="small text-muted">{{ $types[$n['type']] ?? '' }}</td>
                    @foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $m)<td class="montant">@if ($n['filtre'])<x-montant-detail :mesure="$m" :valeur="$n['totaux'][$m]" :filtres="$filtres" :extra="$n['filtre']" />@else @nombre($n['totaux'][$m])@endif</td>@endforeach
                    @foreach (['taux_engagement', 'taux_mandatement', 'taux_decaissement'] as $m)<td class="montant">@taux($n['totaux'][$m])</td>@endforeach</tr>
            @empty
                <tr><td colspan="10" class="text-muted">Aucune donnée pour ces filtres.</td></tr>
            @endforelse
            <tr class="total"><td>TOTAL</td><td></td>@foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $m)<td class="montant" data-testid="total-{{ $m }}">@nombre($totaux[$m])</td>@endforeach
                @foreach (['taux_engagement', 'taux_mandatement', 'taux_decaissement'] as $m)<td class="montant">@taux($totaux[$m])</td>@endforeach</tr>
            </tbody>
        </table>
    </x-carte>
    <p class="small text-muted">Chaque niveau est la somme de ses sous-niveaux ; les taux sont calculés sur les montants cumulés, jamais en moyenne de taux.</p>
</x-layouts.app>
