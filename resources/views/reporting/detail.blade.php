@use('App\Services\Reporting\SituationService')
@use('App\Services\Reporting\SuiviService')
@use('App\Support\Argent')
@php
    $mesure = $detail['mesure'];
    $libelleMesure = SuiviService::MESURES[$mesure];
    $retour = route('situation', SituationService::url($filtres, ['mesure' => null]));
    $params = ['etat' => 'detail-situation'] + SituationService::url($filtres);
    $voir = auth()->user()->peut('engagements.consulter');
@endphp
<x-layouts.app :titre="$libelleMesure.' : détail'" :fil="['Situation financière' => $retour]">
    <x-slot:actions>
        @if ($mesure !== 'disponible')
            @can('reporting.exporter')
                <a class="btn btn-sm btn-primary" href="{{ route('etats.show', $params + ['format' => 'xlsx']) }}"><i aria-hidden="true" class="bi bi-file-earmark-excel"></i> Excel</a>
                <a class="btn btn-sm btn-outline-primary" href="{{ route('etats.show', $params + ['format' => 'pdf']) }}"><i aria-hidden="true" class="bi bi-file-earmark-pdf"></i> PDF</a>
            @endcan
        @endif
        <a class="btn btn-sm btn-outline-secondary" href="{{ $retour }}"><i aria-hidden="true" class="bi bi-arrow-left"></i> Retour</a>
    </x-slot:actions>
    <p class="text-muted">{{ $contexte }}</p>
    @if ($mesure === 'attente')<div class="alert alert-light border small">Décaissements saisis qui attendent leur validation : leur montant est réservé, il ne compte dans aucun cumul tant qu'ils ne sont pas validés.</div>@endif

    @if ($mesure === 'disponible')<div class="alert alert-light border small">Disponible = crédits en vigueur − décaissé validé. Les décaissements en attente de validation (colonne « En attente ») sont réservés à la saisie suivante mais ne sont pas déduits ici.</div>@endif

    @isset($detail['credits'])
        <x-carte :titre="$mesure === 'disponible' ? 'Crédits en vigueur' : 'Crédits'" :corps="false">
            <table class="table table-sm" data-testid="detail-credits">
                <thead><tr><th>Ligne</th><th>Intitulé</th><th>Source</th><th class="montant">Crédit</th></tr></thead>
                <tbody>
                @php $sourcesCodes = \App\Models\SourceFinancement::pluck('code', 'id'); @endphp
                @forelse ($detail['credits']['page'] as $c)
                    <tr><td>{{ $c->ligne_code }}</td><td>{{ $c->ligne_libelle }}</td><td>{{ $sourcesCodes[$c->source_id] ?? '' }}</td><td class="montant">@nombre($c->montant)</td></tr>
                @empty
                    <tr><td colspan="4" class="text-muted">Aucun crédit.</td></tr>
                @endforelse
                <tr class="total"><td colspan="3">TOTAL des crédits</td><td class="montant" data-testid="detail-total-credit">@nombre($detail['credits']['total'])</td></tr>
                </tbody>
            </table>
            @if ($detail['credits']['page']->hasPages())<div class="p-2">{{ $detail['credits']['page']->withQueryString()->links() }}</div>@endif
        </x-carte>
    @endisset

    @isset($detail['evenements'])
        @php $sourcesCodes = \App\Models\SourceFinancement::pluck('code', 'id'); @endphp
        <x-carte :titre="$mesure === 'disponible' ? 'Décaissements validés' : 'Saisies qui composent ce montant'" :corps="false" class="mt-3">
            <table class="table table-sm" data-testid="detail-evenements">
                <thead><tr><th>Dépense</th><th>Phase</th><th>Nature</th><th>Date</th><th>Ligne</th><th>Source</th><th>Bénéficiaire</th><th class="montant">Saisi</th><th class="montant">FCFA</th><th>Statut</th></tr></thead>
                <tbody>
                @forelse ($detail['evenements']['page'] as $e)
                    <tr>
                        <td>@if ($voir)<a href="{{ route('depenses.show', $e->operation_id) }}">{{ $e->reference }}</a>@else{{ $e->reference }}@endif<div class="small text-muted">{{ $e->objet }}</div></td>
                        <td>{{ $e->phase_libelle }}</td><td>{{ \App\Models\Evenement::NATURES[$e->nature] }}</td><td>{{ \Illuminate\Support\Carbon::parse($e->date_evenement)->format('d/m/Y') }}</td>
                        <td>{{ $e->ligne_code }}</td><td>{{ $sourcesCodes[$e->source_id] ?? '' }}</td><td>{{ $e->beneficiaire }}</td>
                        <td class="montant">@if ($e->devise_code && $e->devise_code !== \App\Models\Devise::REFERENCE){{ Argent::formatDevise(Argent::str((string) $e->montant_devise), $e->devise_code) }}@endif</td>
                        <td class="montant">@nombre($e->montant)</td>
                        <td><span class="badge text-bg-{{ \App\Models\Evenement::COULEURS[$e->statut] }}">{{ \App\Models\Evenement::STATUTS[$e->statut] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-muted">Aucune saisie.</td></tr>
                @endforelse
                <tr class="total"><td colspan="8">TOTAL{{ $mesure === 'attente' ? ' (en attente)' : ' (validé)' }}</td><td class="montant" data-testid="detail-total-evenements">@nombre($detail['evenements']['total'])</td><td></td></tr>
                </tbody>
            </table>
            @if ($detail['evenements']['page']->hasPages())<div class="p-2">{{ $detail['evenements']['page']->withQueryString()->links() }}</div>@endif
        </x-carte>
    @endisset

    <x-carte class="mt-3"><div class="d-flex justify-content-between"><strong>{{ $libelleMesure }}{{ $mesure === 'disponible' ? ' (crédits − décaissé)' : '' }}</strong><strong data-testid="detail-total">@nombre($detail['total'])</strong></div></x-carte>
</x-layouts.app>
