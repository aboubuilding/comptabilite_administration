@use('App\Services\Ptba\EcartsService')
@use('App\Support\Argent')
<x-layouts.app titre="Suivi physique">
    @if ($ptba)
        <x-slot:actions>
            @can('reporting.exporter')
                <a class="btn btn-sm btn-primary" href="{{ route('etats.show', ['etat' => 'ecarts-physique-financier', 'ptba_id' => $ptba->id, 'exercice_id' => 'tous', 'format' => 'xlsx']) }}"><i aria-hidden="true" class="bi bi-file-earmark-excel"></i> Excel</a>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('etats.show', ['etat' => 'ecarts-physique-financier', 'ptba_id' => $ptba->id, 'exercice_id' => 'tous', 'format' => 'pdf']) }}"><i aria-hidden="true" class="bi bi-file-earmark-pdf"></i> PDF</a>
            @endcan
        </x-slot:actions>
    @endif
    <x-filtres :reset="route('suivi.ecarts')"><x-champ nom="ptba_id" libelle="PTBA (version en vigueur)" :options="$ptbas" :valeur="$ptba?->id" :vide="false" col="col-md-4" data-auto-submit="1" /></x-filtres>
    @include('suivi._onglets')
    @if (! $ptba)
        <p class="text-muted">Aucun PTBA pour l’exercice actif.</p>
    @else
        <x-carte :corps="false">
            <table class="table table-sm table-hover" data-testid="ecarts">
                <thead><tr><th>Élément</th><th class="montant">Coût prévu</th><th class="montant">Décaissé</th><th class="montant">Physique</th><th class="montant">Financier</th><th class="montant">Écart (points)</th><th>Alerte</th></tr></thead>
                <tbody>
                @forelse ($ecarts['lignes'] as $l)
                    <tr class="{{ $l['type'] === 'composante' ? 'fw-semibold' : '' }}">
                        <td style="padding-left: {{ 0.5 + $l['niveau'] * 1.5 }}rem">{{ $l['noeud']->code }} — {{ $l['noeud']->libelle }} @if ($l['type'] === 'activite' && ! $l['mesurables'])<span class="badge text-bg-light border">Sans cible</span>@endif</td>
                        <td class="montant">@nombre($l['cout'])</td><td class="montant">@nombre($l['paye'])</td><td class="montant">@taux($l['physique'])</td><td class="montant">@taux($l['financier'])</td>
                        <td class="montant">@if ($l['ecart'] !== null){{ ($l['ecart'] > 0 ? '+' : '').Argent::formatTaux($l['ecart']) }}@else — @endif</td>
                        <td>@if ($l['alerte'])<span class="badge text-bg-{{ $l['alerte'] === 'depense_en_avance' ? 'danger' : 'warning' }}">{{ EcartsService::ALERTES[$l['alerte']] }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">Aucune activité.</td></tr>
                @endforelse
                @php $t = $ecarts['total']; @endphp
                <tr class="total"><td>TOTAL ({{ $t['mesurables'] }} activité(s) mesurable(s) sur {{ $t['activites'] }})</td><td class="montant" data-testid="ecart-cout">@nombre($t['cout'])</td><td class="montant">@nombre($t['paye'])</td><td class="montant" data-testid="ecart-physique">@taux($t['physique'])</td><td class="montant" data-testid="ecart-financier">@taux($t['financier'])</td>
                    <td class="montant">@if ($t['ecart'] !== null){{ ($t['ecart'] > 0 ? '+' : '').Argent::formatTaux($t['ecart']) }}@else — @endif</td><td>@if ($t['alerte'])<span class="badge text-bg-{{ $t['alerte'] === 'depense_en_avance' ? 'danger' : 'warning' }}">{{ EcartsService::ALERTES[$t['alerte']] }}</span>@endif</td></tr>
                </tbody>
            </table>
        </x-carte>
        <p class="small text-muted">Physique = moyenne des taux de réalisation des résultats attendus, pondérée par le coût des activités. Financier = décaissé validé / coût prévu, calculé sur les montants cumulés. Seules les activités qui ont une cible entrent dans la comparaison : les coûts et décaissés des composantes et du total ne portent que sur elles. Alerte au-delà de {{ EcartsService::SEUIL }} points d'écart.</p>
    @endif
</x-layouts.app>
