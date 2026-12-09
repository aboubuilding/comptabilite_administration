@use('App\Support\Argent')
@use('App\Services\Reporting\SituationService')
<x-layouts.app titre="Tableau de bord">
    @if (! $financier)
        <x-carte><p class="mb-0">Bienvenue. Utilisez le menu pour accéder aux modules autorisés pour votre profil.</p></x-carte>
    @else
    @php
        
        
        $lien = fn (array $extra = []) => route('situation', SituationService::url($filtres, $extra));
        $listes = array_filter(['exercice_id' => $filtres['exercice_id'] ?? 'tous', 'direction_id' => $filtres['direction_id'], 'ptba_id' => $filtres['ptba_id'], 'source_id' => $filtres['source_id']]);
    @endphp
    <x-filtres-situation :filtres="$filtres" :exercices="$exercices" :directions="$directions" :ptbas="$ptbas->pluck('code', 'id')->union(\App\Models\Ptba::pluck('code', 'id'))" :sources="$sources" :bailleurs="$bailleurs" :reset="route('tableau-de-bord')" />
    <div class="row g-2 mb-2">
        <x-kpi libelle="PTBA" :valeur="$ptbas->count()" :detail="$ptbas->where('statut.value', 'en_execution')->count().' en cours'" :lien="auth()->user()->peut('ptba.consulter') ? route('ptbas.index', ['exercice_id' => $filtres['exercice_id'] ?? 'tous']) : null" />
        <x-kpi libelle="Budget prévisionnel" :valeur="Argent::format($totaux['credit'])" :detail="'PTBA : '.Argent::format($totauxPtba['credit'], false)" :lien="$lien(['par' => 'ptba'])" />
        <x-kpi libelle="Engagé" :valeur="Argent::format($totaux['engage'])" :lien="$lien(['par' => 'ligne'])" />
        <x-kpi libelle="Ordonnancé" :valeur="Argent::format($totaux['mandate'])" :lien="$lien(['par' => 'ligne'])" />
        <x-kpi libelle="Décaissé" :valeur="Argent::format($totaux['paye'])" :lien="$lien(['par' => 'ligne'])" />
        <x-kpi libelle="En attente de validation" :valeur="Argent::format($totaux['attente'])" detail="Réservé, hors cumul" :lien="Argent::positif($totaux['attente']) ? route('situation.detail', SituationService::url($filtres, ['mesure' => 'attente'])) : null" />
        <x-kpi libelle="Solde disponible" :valeur="Argent::format($totaux['disponible'])" :lien="$lien(['par' => 'source'])" />
        <x-kpi libelle="Taux d'engagement des PTBA" :valeur="Argent::formatTaux($totauxPtba['taux_engagement'])" :detail="'Ordonnancement '.Argent::formatTaux($totauxPtba['taux_mandatement']).' · décaissement '.Argent::formatTaux($totauxPtba['taux_decaissement'])" :lien="$lien(['rattachement' => 'ptba', 'par' => 'ptba'])" />
        <x-kpi libelle="Exécution physique" :valeur="Argent::formatTaux($tauxPhysique)" detail="Pondéré par le coût des activités" :lien="auth()->user()->peut('ptba.consulter') ? route('suivi') : null" />
    </div>
    <div class="row">
        @foreach ($graphiques as $titre => $g)
            <div class="col-lg-6"><x-carte :titre="$titre"><div class="graphique"><canvas data-graphique="{{ json_encode($g) }}" role="img" aria-label="{{ $titre }}"></canvas></div></x-carte></div>
        @endforeach
    </div>
    <div class="row">
        <div class="col-lg-6"><x-carte titre="Activités en retard" :corps="false"><table class="table table-sm"><tbody>
            @forelse ($retards->take(8) as $a)<tr><td><a href="{{ route('activites', ['ptba_id' => $a['ptba']->id, 'retard' => 1, 'exercice_id' => $a['ptba']->exercice_id]) }}">{{ $a['noeud']->code }} — {{ $a['noeud']->libelle }}</a><div class="small text-muted">{{ $a['ptba']->code }} · fin prévue @date($a['noeud']->date_fin)</div></td><td class="montant">@taux($a['taux'])</td></tr>@empty<tr><td class="text-muted">Aucune activité en retard.</td></tr>@endforelse
        </tbody></table></x-carte></div>
        <div class="col-lg-6"><x-carte titre="Écarts physique et financier" :corps="false">
            <table class="table table-sm" data-testid="alertes-ecarts"><tbody>
                @forelse ($alertesEcarts->take(8) as $l)<tr><td><a href="{{ route('suivi.ecarts', ['ptba_id' => $l['ptba']->id]) }}">{{ $l['noeud']->code }} — {{ $l['noeud']->libelle }}</a><div class="small text-muted">{{ $l['ptba']->code }} · physique @taux($l['physique']) · financier @taux($l['financier'])</div></td><td class="text-end"><span class="badge text-bg-{{ $l['alerte'] === 'depense_en_avance' ? 'danger' : 'warning' }}">{{ \App\Services\Ptba\EcartsService::ALERTES[$l['alerte']] }}</span></td></tr>@empty<tr><td class="text-muted">Aucun écart au-delà de {{ \App\Services\Ptba\EcartsService::SEUIL }} points.</td></tr>@endforelse
            </tbody></table></x-carte></div>
        <div class="col-lg-6"><x-carte titre="Saisies à valider" :corps="false">
            <x-slot:actions>@if ($aValider->isNotEmpty())<a class="small" href="{{ route('depenses.index', ['a_valider' => 1, 'exercice_id' => 'tous']) }}">Tout voir ({{ $aValider->count() }})</a>@endif </x-slot:actions>
            <table class="table table-sm" data-testid="a-valider-tdb"><tbody>@forelse ($aValider->take(8) as $x)<tr><td><a href="{{ route('depenses.show', $x->operation_id) }}">{{ $x->operation->reference }}</a> <span class="small">{{ $x->phase->libelle }} · {{ $x->operation->beneficiaire }}</span></td><td class="montant">@nombre($x->montant)</td></tr>@empty<tr><td class="text-muted">Aucune saisie à valider.</td></tr>@endforelse</tbody></table></x-carte></div>
        <div class="col-12"><x-carte titre="Dernières dépenses" :corps="false"><table class="table table-sm"><tbody>@forelse ($recentes as $e)<tr><td><a href="{{ route('depenses.show', $e) }}">{{ $e->reference }}</a></td><td>{{ $e->objet }}</td><td>{{ $e->beneficiaire }}</td><td class="small text-muted">{{ $e->updated_at->format('d/m/Y H:i') }}</td></tr>@empty<tr><td class="text-muted">Aucune dépense.</td></tr>@endforelse</tbody></table></x-carte></div>
    </div>
    @endif
</x-layouts.app>
