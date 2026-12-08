@use('App\Services\Reporting\SituationService')
@use('App\Support\Argent')
<x-layouts.app titre="Situation financière">
        <x-filtres-situation :filtres="$filtres" :exercices="$exercices" :directions="$directions" :ptbas="$ptbas" :sources="$sources" :bailleurs="$bailleurs" :reset="route('situation')">
        <x-champ nom="par" libelle="Regrouper par" :options="SituationService::DIMENSIONS" :valeur="$par" :vide="false" col="col-6 col-md-2" id="f-par" />
    </x-filtres-situation>
    <div class="row g-2 mb-3">
        <x-kpi libelle="Ordonnancé / engagé" :valeur="Argent::formatTaux($totaux['mandate_sur_engage'])" /><x-kpi libelle="Décaissé / ordonnancé" :valeur="Argent::formatTaux($totaux['decaisse_sur_mandate'])" />
        <x-kpi libelle="Reste à mandater" :valeur="Argent::format($totaux['reste_a_mandater'])" /><x-kpi libelle="Reste à payer" :valeur="Argent::format($totaux['reste_a_payer'])" />
    </div>
    <x-carte :corps="false">
        <table class="table table-sm table-hover" data-testid="situation">
            <thead><tr><th>{{ SituationService::DIMENSIONS[$par] }}</th><th class="montant">Crédits</th><th class="montant">Engagé</th><th class="montant">Ordonnancé</th><th class="montant">Décaissé</th><th class="montant">Disponible</th><th class="montant">Tx eng.</th><th class="montant">Tx ordo.</th><th class="montant">Tx décais.</th></tr></thead>
            <tbody>
            @forelse ($groupes as $g)
                @php $t = $g['totaux']; @endphp
                <tr><td>
                        @if ($g['filtre'])<a href="{{ route('situation', SituationService::url($filtres, $g['filtre'] + ['par' => 'ligne'])) }}">{{ $g['libelle'] }}</a>@else{{ $g['libelle'] }}@endif</td>
                    @foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $c)<td class="montant">@nombre($t[$c])</td>@endforeach
                    @foreach (['taux_engagement', 'taux_mandatement', 'taux_decaissement'] as $c)<td class="montant">@taux($t[$c])</td>@endforeach</tr>
            @empty
                <tr><td colspan="9" class="text-muted">Aucune donnée pour ces filtres.</td></tr>
            @endforelse
            <tr class="total"><td>TOTAL</td>@foreach (['credit', 'engage', 'mandate', 'paye', 'disponible'] as $c)<td class="montant" data-testid="total-{{ $c }}">@nombre($totaux[$c])</td>@endforeach
                @foreach (['taux_engagement', 'taux_mandatement', 'taux_decaissement'] as $c)<td class="montant">@taux($totaux[$c])</td>@endforeach</tr>
            </tbody>
        </table>
    </x-carte>
    @can('engagements.consulter')<p class="small">Détail des opérations : <a href="{{ route('etats.show', ['etat' => 'engagements'] + SituationService::url($filtres)) }}">engagements</a> · <a href="{{ route('etats.show', ['etat' => 'mandatements'] + SituationService::url($filtres)) }}">mandats</a> · <a href="{{ route('etats.show', ['etat' => 'decaissements'] + SituationService::url($filtres)) }}">paiements</a></p>@endcan
</x-layouts.app>
