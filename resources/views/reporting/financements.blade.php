@use('App\Support\Argent')
<x-layouts.app titre="Financements par source">
        <x-filtres-situation :filtres="$filtres" :exercices="$exercices" :directions="$directions" :ptbas="$ptbas" :sources="$sources" :bailleurs="$bailleurs" :reset="route('financements')" />
    <x-carte :corps="false"><table class="table table-hover" data-testid="financements">
        <thead><tr><th>Source</th><th>Bailleur</th><th class="montant">Contribution (crédits)</th><th class="montant">Part</th><th class="montant">Mobilisé</th><th class="montant">Engagé</th><th class="montant">Ordonnancé</th><th class="montant">Décaissé</th><th class="montant">Solde disponible</th></tr></thead><tbody>
        @forelse ($rangs as $r)
            <tr><td><strong>{{ $r['source']->code }}</strong> {{ $r['source']->libelle }}</td><td>{{ $r['source']->bailleur?->sigle ?? '—' }}</td><td class="montant">@nombre($r['totaux']['credit'])</td><td class="montant">@taux(Argent::taux($r['totaux']['credit'], $total['credit']))</td><td class="montant">@nombre($r['mobilise'])</td><td class="montant">@nombre($r['totaux']['engage'])</td><td class="montant">@nombre($r['totaux']['mandate'])</td><td class="montant">@nombre($r['totaux']['paye'])</td><td class="montant">@nombre($r['totaux']['disponible'])</td></tr>
        @empty<tr><td colspan="9" class="text-muted">Aucun financement.</td></tr>@endforelse
        <tr class="total"><td colspan="2">TOTAL</td><td class="montant">@nombre($total['credit'])</td><td class="montant">@taux(Argent::taux($total['credit'], $total['credit']))</td><td class="montant">@nombre($totalMobilise)</td><td class="montant">@nombre($total['engage'])</td><td class="montant">@nombre($total['mandate'])</td><td class="montant">@nombre($total['paye'])</td><td class="montant">@nombre($total['disponible'])</td></tr>
    </tbody></table></x-carte>
    <p class="small text-muted">La contribution correspond aux crédits prévisionnels en vigueur ; « Mobilisé » aux fonds effectivement reçus.</p>
</x-layouts.app>
