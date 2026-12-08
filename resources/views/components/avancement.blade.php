{{-- Engagé, ordonnancé, décaissé rapportés à une même base (montant du TDR ou du marché, ou crédits). --}}
@use('App\Support\Argent')
@props(['base', 'engage' => '0', 'mandate' => '0', 'paye' => '0', 'compact' => false])
<div {{ $attributes->class(['avancement', 'avancement-compact' => $compact]) }}>
    @foreach ([['engage', 'Engagé', $engage], ['mandate', 'Ordonnancé', $mandate], ['paye', 'Décaissé', $paye]] as [$cle, $libelle, $montant])
        @php
            $taux = Argent::taux($montant ?? '0', $base ?? '0');
            $largeur = $taux === null ? '0' : Argent::min($taux, '100');
        @endphp
        <div class="avancement-ligne" data-testid="avancement-{{ $cle }}">
            <span class="avancement-libelle">{{ $libelle }}</span>
            <div class="progress" role="progressbar" aria-label="{{ $libelle }}" aria-valuenow="{{ $largeur }}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar barre-{{ $cle }}" style="width: {{ $largeur }}%"></div>
            </div>
            <span class="avancement-valeur">{{ Argent::format($montant ?? '0', false) }} <strong>{{ Argent::formatTaux($taux) }}</strong></span>
        </div>
    @endforeach
</div>
