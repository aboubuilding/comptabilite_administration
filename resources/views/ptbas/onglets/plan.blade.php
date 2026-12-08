@use('App\Support\Argent')
@php
    $u = auth()->user();
    $lecture = \App\Support\Tenancy\Tenant::lectureSeule();
    $total = $arbre['total'];
    $actif = $ptba->statut->value === 'en_execution';
    $peutFiger = $modifiable && ! $arbre['initial'] && $arbre['racines'];
    $peutImporter = $modifiable && $u->peut('imports.gerer', $ptba->direction_id);
@endphp

@if (! $modifiable && ! $lecture)
    <div class="alert alert-light border small"><i aria-hidden="true" class="bi bi-lock"></i>
        @if ($version->statut === 'figee') Vous consultez le budget initial figé : il ne se modifie pas.
        @elseif (! $actif) Ce PTBA est « {{ $ptba->statut->label() }} » : il ne se modifie plus.
        @else Vous consultez ce PTBA sans droit de saisie. @endif
    </div>
@endif

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
    <p class="small text-muted mb-0">Le budget se saisit sur les activités et se cumule vers les composantes. Le budget d'une composante est le plafond de ses sous-composantes et activités, ainsi que de leurs TDR et marchés.</p>
    <div class="btn-group">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-deplier="1"><i aria-hidden="true" class="bi bi-arrows-expand"></i> Tout déplier</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-deplier="0"><i aria-hidden="true" class="bi bi-arrows-collapse"></i> Tout replier</button>
    </div>
</div>

<div data-testid="arbre">
    <div class="niveau niveau-ptba">
        <div class="niveau-tete">
            <div>
                <div class="fw-bold"><i aria-hidden="true" class="bi bi-journal-richtext"></i> {{ $ptba->code }} — {{ $ptba->intitule }}</div>
                <div class="niveau-chiffres" data-testid="chiffres-ptba">
                    <span>Budget des activités <strong>{{ Argent::format($total['cout'], false) }}</strong></span>
                    @if (! Argent::egal($total['cout'], $total['credit']))<span>Financé <strong>{{ Argent::format($total['credit'], false) }}</strong></span>@endif
                    <span>Disponible <strong>{{ Argent::format(Argent::moins($total['ouvert'], $total['engage']), false) }}</strong></span>
                    @if ($arbre['initial'])<span data-testid="ecart-initial">Initial <strong>{{ Argent::format($total['initial'], false) }}</strong> · écart <strong>{{ Argent::format(Argent::moins($total['cout'], $total['initial']), false) }}</strong></span>@endif
                </div>
            </div>
            <div><x-avancement :base="$total['ouvert']" :engage="$total['engage']" :mandate="$total['mandate']" :paye="$total['paye']" /></div>
            <div class="dropdown text-end">
                <button type="button" class="btn btn-sm btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-label="Actions du PTBA {{ $ptba->code }}"><i aria-hidden="true" class="bi bi-gear"></i> Actions</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    @if ($modifiable)<li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#ajout-composante-0"><i aria-hidden="true" class="bi bi-plus-circle"></i> Ajouter une composante</button></li>@endif
                    @if ($modifiable)<li><a class="dropdown-item" href="{{ route('ptbas.edit', $ptba) }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier les informations</a></li>@endif
                    <li><a class="dropdown-item" href="{{ route('ptbas.show', [$ptba, 'onglet' => 'budget', 'version' => $version->id]) }}"><i aria-hidden="true" class="bi bi-cash-stack"></i> Budget total et sources</a></li>
                    @if ($peutFiger)<li><form method="POST" action="{{ route('ptbas.action', $ptba) }}" data-confirm="Figer le budget initial ? Cette photo de référence ne pourra plus être refaite.">@csrf<input type="hidden" name="action" value="figer"><button class="dropdown-item"><i aria-hidden="true" class="bi bi-camera"></i> Figer le budget initial</button></form></li>@endif
                    @if ($peutImporter)<li><a class="dropdown-item" href="{{ route('imports.index', ['ptba_id' => $ptba->id]) }}"><i aria-hidden="true" class="bi bi-file-earmark-arrow-up"></i> Importer depuis Excel</a></li>@endif
                    @can('reporting.exporter')
                        <li><a class="dropdown-item" href="{{ route('ptbas.excel', $ptba) }}"><i aria-hidden="true" class="bi bi-file-earmark-excel"></i> Exporter en Excel</a></li>
                        <li><a class="dropdown-item" href="{{ route('etats.show', ['etat' => 'ptba-complet', 'ptba_id' => $ptba->id]) }}"><i aria-hidden="true" class="bi bi-printer"></i> État complet</a></li>
                        <li><a class="dropdown-item" href="{{ route('etats.show', ['etat' => 'programmation-financiere', 'ptba_id' => $ptba->id]) }}"><i aria-hidden="true" class="bi bi-calendar3"></i> Programmation financière (état)</a></li>
                    @endcan
                    <li><a class="dropdown-item" href="{{ route('ptbas.show', [$ptba, 'onglet' => 'gestion']) }}"><i aria-hidden="true" class="bi bi-sliders"></i> Clôture, duplication et pièces</a></li>
                </ul>
            </div>
        </div>
    </div>

    @if (! $arbre['racines'])
        <div class="alert alert-info" data-testid="arbre-vide">
            <i aria-hidden="true" class="bi bi-info-circle"></i> Ce PTBA est vide. Ajoutez une composante avec son budget, puis ses activités.
            @if ($modifiable)<x-bouton-modale cible="ajout-composante-0" icone="plus-lg" class="ms-2">Ajouter une composante</x-bouton-modale>@endif
        </div>
    @endif

    @foreach ($arbre['racines'] as $branche)
        @include('ptbas.onglets.niveau', ['branche' => $branche])
    @endforeach
</div>

@if ($modifiable)
    <x-modale modale-id="ajout-composante-0" titre="Ajouter une composante" icone="plus-circle" :action="route('ptbas.elements.store', $ptba)" bouton="Ajouter" :caches="['type' => 'composante']">
        @include('ptbas.champs-niveau', ['n' => null])
    </x-modale>
@endif
