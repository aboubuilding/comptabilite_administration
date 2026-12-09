@use('App\Services\Reporting\SituationService')
@use('App\Support\Argent')
<x-layouts.app titre="Situation financière">
        <x-filtres-situation :filtres="$filtres" :exercices="$exercices" :directions="$directions" :ptbas="$ptbas" :sources="$sources" :bailleurs="$bailleurs" :reset="route('situation')">
        <x-champ nom="par" libelle="Regrouper par" :options="SituationService::DIMENSIONS" :valeur="$par" :vide="false" col="col-6 col-md-2" id="f-par" />
    </x-filtres-situation>
    @include('reporting._onglets')
    <div class="row g-2 mb-3">
        <x-kpi libelle="Ordonnancé / engagé" :valeur="Argent::formatTaux($totaux['mandate_sur_engage'])" /><x-kpi libelle="Décaissé / ordonnancé" :valeur="Argent::formatTaux($totaux['decaisse_sur_mandate'])" />
        <x-kpi libelle="Reste à ordonnancer" :valeur="Argent::format($totaux['reste_a_mandater'])" /><x-kpi libelle="Reste à décaisser" :valeur="Argent::format($totaux['reste_a_payer'])" />
    </div>
    <x-carte :corps="false">
        <table class="table table-sm table-hover" data-testid="situation">
            <thead><tr><th>{{ SituationService::DIMENSIONS[$par] }}</th><th class="montant">Crédits</th><th class="montant">Engagé</th><th class="montant">Ordonnancé</th><th class="montant">Décaissé</th><th class="montant">Disponible</th><th class="montant">Tx eng.</th><th class="montant">Tx ordo.</th><th class="montant">Tx décais.</th><th class="montant">En attente</th></tr></thead>
            <tbody>
            @forelse ($groupes as $g)
                @php $t = $g['totaux']; @endphp
                <tr><td>
                        @if ($g['filtre'])<a href="{{ route('situation', SituationService::url($filtres, $g['filtre'] + ['par' => 'ligne'])) }}">{{ $g['libelle'] }}</a>@else{{ $g['libelle'] }}@endif</td>
                    @foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $c)<td class="montant"><x-montant-detail :mesure="$c" :valeur="$t[$c]" :filtres="$filtres" :extra="$g['filtre']" /></td>@endforeach
                    @foreach (['taux_engagement', 'taux_mandatement', 'taux_decaissement'] as $c)<td class="montant">@taux($t[$c])</td>@endforeach
                    <td class="montant"><x-montant-detail mesure="attente" :valeur="$t['attente']" :filtres="$filtres" :extra="$g['filtre']" /></td></tr>
            @empty
                <tr><td colspan="10" class="text-muted">Aucune donnée pour ces filtres.</td></tr>
            @endforelse
            <tr class="total"><td>TOTAL</td>@foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $c)<td class="montant" data-testid="total-{{ $c }}"><x-montant-detail :mesure="$c" :valeur="$totaux[$c]" :filtres="$filtres" /></td>@endforeach
                @foreach (['taux_engagement', 'taux_mandatement', 'taux_decaissement'] as $c)<td class="montant">@taux($totaux[$c])</td>@endforeach
                <td class="montant" data-testid="total-attente"><x-montant-detail mesure="attente" :valeur="$totaux['attente']" :filtres="$filtres" /></td></tr>
            </tbody>
        </table>
    </x-carte>
    <p class="small text-muted">Cliquez sur un montant pour voir les saisies qui le composent. « En attente » : décaissements saisis non encore validés, réservés et hors cumul.</p>
</x-layouts.app>
