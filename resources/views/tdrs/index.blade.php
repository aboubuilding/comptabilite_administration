@use('App\Support\Argent')
<x-layouts.app titre="Termes de référence (TDR)">
    <x-slot:actions>@can('tdr.gerer')<a class="btn btn-primary btn-sm" href="{{ route('tdrs.create') }}"><i aria-hidden="true" class="bi bi-file-earmark-plus"></i> Nouveau TDR</a>@endcan</x-slot:actions>
    <x-filtres :reset="route('tdrs.index')">
        <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="request('exercice_id', $exerciceId)" :vide="false" col="col-md-2" />
        <x-champ nom="ptba_id" libelle="PTBA" :options="$ptbas" :valeur="request('ptba_id')" vide="Tous" col="col-md-3" />
        <x-champ nom="statut" libelle="Statut" :options="\App\Models\Tdr::STATUTS" :valeur="request('statut')" vide="Tous" col="col-md-2" />
        <x-champ nom="q" libelle="Recherche" :valeur="request('q')" col="col-md-3" />
    </x-filtres>

    <div class="row g-2 mb-3">
        <x-kpi libelle="Montant des TDR" :valeur="Argent::format($totaux['montant'])" />
        <x-kpi libelle="Engagé" :valeur="Argent::format($totaux['engage'])" :detail="Argent::formatTaux(Argent::taux($totaux['engage'], $totaux['montant']))" />
        <x-kpi libelle="Ordonnancé" :valeur="Argent::format($totaux['mandate'])" :detail="Argent::formatTaux(Argent::taux($totaux['mandate'], $totaux['montant']))" />
        <x-kpi libelle="Décaissé" :valeur="Argent::format($totaux['paye'])" :detail="Argent::formatTaux(Argent::taux($totaux['paye'], $totaux['montant']))" />
    </div>

    <div data-testid="liste-tdr">
        @forelse ($tdrs as $t)
            @php $x = $suivi[$t->id]; $a = $activites[$t->activite_element_id] ?? null; @endphp
            <div class="carte {{ $t->estActif() ? '' : 'text-muted' }}" data-testid="tdr-{{ $t->reference }}"><div class="carte-corps">
                <div class="row g-3 align-items-center">
                    <div class="col-lg-5">
                        <div><a class="fw-bold" href="{{ route('tdrs.show', $t) }}">{{ $t->reference }}</a> @unless ($t->estActif())<span class="badge text-bg-dark">Annulé</span>@endunless</div>
                        <div>{{ $t->titre }}</div>
                        <div class="small text-muted">{{ $t->ptba->code }}@if ($a) · @if ($a['composante']){{ $a['composante']->code }} › @endif{{ $a['activite']->code }} {{ $a['activite']->libelle }}@endif</div>
                        <div class="small text-muted"><i aria-hidden="true" class="bi bi-person"></i> {{ $t->responsable?->name ?? '—' }} · <i aria-hidden="true" class="bi bi-calendar3"></i> @date($t->date_debut) → @date($t->date_fin)</div>
                    </div>
                    <div class="col-lg-5"><x-avancement :base="$t->montant" :engage="$x['engage']" :mandate="$x['mandate']" :paye="$x['paye']" /></div>
                    <div class="col-lg-2 text-lg-end">
                        <div class="small text-muted">Montant du TDR</div>
                        <div class="fw-bold">@montant($t->montant)</div>
                        <div class="small text-muted mb-1">Reste à décaisser : @nombre(Argent::moins($t->montant, $x['paye']))</div>
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('tdrs.show', $t) }}"><i aria-hidden="true" class="bi bi-eye"></i> Ouvrir</a>
                    </div>
                </div>
            </div></div>
        @empty
            <div class="alert alert-light border">Aucun TDR pour ces critères. Un TDR se crée depuis une activité d'un PTBA en cours (menu « Actions » de l'activité).</div>
        @endforelse
    </div>
    {{ $tdrs->links() }}
</x-layouts.app>
