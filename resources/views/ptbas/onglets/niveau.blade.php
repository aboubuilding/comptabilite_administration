@use('App\Support\Argent')
@php
    $n = $branche['noeud'];
    $f = $branche['figures'];
    $id = $n->ptba_element_id;
    $activite = $branche['type'] === 'activite';
    $env = $branche['enveloppe'];
    $repliable = $branche['enfants'] || $branche['executions'];
    $executable = $activite && ! $lecture && $actif && $version->statut === 'en_vigueur';
    $fiche = route('ptbas.elements.show', [$ptba, $id, 'version' => $version->id]);
@endphp
<div class="niveau niveau-{{ $branche['type'] }}" data-testid="niveau-{{ $n->code }}">
    <div class="niveau-tete">
        <div>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                @if ($repliable)<button type="button" class="btn btn-sm btn-link p-0 bascule-niveau" data-bs-toggle="collapse" data-bs-target="#contenu-{{ $id }}" aria-expanded="true" aria-label="Déplier ou replier {{ $n->code }}"><i aria-hidden="true" class="bi bi-chevron-down"></i></button>@endif
                <span class="badge text-bg-light border">{{ $branche['libelle_niveau'] }}</span>
                <a href="{{ $fiche }}"><strong>{{ $n->code }}</strong> {{ $n->libelle }}</a>
                @if ($n->non_planifiee)<span class="badge text-bg-info">Non planifiée</span>@endif
            </div>
            @if (! $activite)
                {{-- Enveloppe de la composante : budget réparti et TDR / marchés, comparés au budget. --}}
                <div class="niveau-chiffres" data-testid="enveloppe-{{ $n->code }}">
                    @if ($env && $env['budget'] !== null)
                        <span>Budget <strong>{{ Argent::format($env['budget'], false) }}</strong></span>
                        <span>Réparti <strong>{{ Argent::format($env['reparti'], false) }}</strong></span>
                        <span class="{{ Argent::superieur($env['reparti'], $env['budget']) ? 'text-danger' : '' }}">Reste à répartir <strong>{{ Argent::format(Argent::moins($env['budget'], $env['reparti']), false) }}</strong></span>
                        <span class="{{ Argent::superieur($env['execution'], $env['budget']) ? 'text-danger' : '' }}">TDR et marchés <strong>{{ Argent::format($env['execution'], false) }}</strong> ({{ Argent::formatTaux(Argent::taux($env['execution'], $env['budget'])) }})</span>
                    @else
                        <span class="badge text-bg-warning">Budget à fixer</span>
                    @endif
                </div>
            @endif
            <div class="niveau-chiffres">
                @if ($activite)
                    <span>Budget <strong>{{ Argent::format($f['cout'], false) }}</strong></span>
                    @if (! Argent::egal($f['cout'], $f['credit']))<span>Financé <strong>{{ Argent::format($f['credit'], false) }}</strong></span>@endif
                    <span class="{{ Argent::superieur($f['elements'], $f['cout']) ? 'text-danger' : '' }}">TDR et marchés <strong>{{ Argent::format($f['elements'], false) }}</strong></span>
                @endif
                <span>Disponible <strong>{{ Argent::format(Argent::moins($f['ouvert'], $f['engage']), false) }}</strong></span>
                @if (Argent::positif($f['initial']) || ($arbre['initial'] && Argent::positif($f['cout'])))<span>Initial <strong>{{ Argent::format($f['initial'], false) }}</strong> · écart <strong>{{ Argent::format(Argent::moins($f['cout'], $f['initial']), false) }}</strong></span>@endif
                @if ($activite)<span>{{ $n->responsable?->name ?? 'sans responsable' }} · @date($n->date_debut) → @date($n->date_fin)</span>
                @else<span>{{ collect($branche['enfants'])->where('type', 'activite')->count() }} activité(s)</span>@endif
            </div>
            @if ($activite)
                <div class="niveau-chiffres" data-testid="resultats-{{ $n->code }}">
                    @forelse ($branche['resultats'] as $r)
                        <span><i aria-hidden="true" class="bi bi-bullseye"></i> {{ $r['libelle'] }} : <strong>{{ Argent::format($r['realise'], false) }} / {{ Argent::format($r['cible'], false) }}</strong> {{ $r['unite'] }} ({{ Argent::formatTaux($r['taux']) }})</span>
                    @empty
                        <span class="text-warning-emphasis"><i aria-hidden="true" class="bi bi-bullseye"></i> Aucun résultat attendu</span>
                    @endforelse
                </div>
            @endif
        </div>
        <div><x-avancement :base="$f['ouvert']" :engage="$f['engage']" :mandate="$f['mandate']" :paye="$f['paye']" compact /></div>
        <div class="dropdown text-end">
            <button type="button" class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-label="Actions {{ $n->code }}"><i aria-hidden="true" class="bi bi-gear"></i> Actions</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ $fiche }}"><i aria-hidden="true" class="bi bi-eye"></i> Voir le détail</a></li>
                @if (! $activite && $modifiable)
                    <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#ajout-composante-{{ $id }}"><i aria-hidden="true" class="bi bi-folder-plus"></i> Ajouter une composante</button></li>
                    <li><a class="dropdown-item" href="{{ route('ptbas.elements.create', [$ptba, 'parent' => $id]) }}"><i aria-hidden="true" class="bi bi-plus-circle"></i> Ajouter une activité</a></li>
                    <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#budget-composante-{{ $id }}"><i aria-hidden="true" class="bi bi-piggy-bank"></i> Gérer le budget</button></li>
                    <li><a class="dropdown-item" href="{{ route('ptbas.elements.show', [$ptba, $id, 'modale' => 'repartition']) }}"><i aria-hidden="true" class="bi bi-bank"></i> Répartir par source</a></li>
                @endif
                @if ($activite && $modifiable)
                    <li><a class="dropdown-item" href="{{ route('ptbas.elements.show', [$ptba, $id, 'modale' => 'budget']) }}"><i aria-hidden="true" class="bi bi-calculator"></i> Budgétiser par source</a></li>
                    <li><a class="dropdown-item" href="{{ route('ptbas.activites.programmation', [$ptba, $id]) }}"><i aria-hidden="true" class="bi bi-calendar3"></i> Programmation financière</a></li>
                @endif
                @if ($executable)
                    @if ($u->peut('tdr.gerer', $ptba->direction_id))<li><a class="dropdown-item" href="{{ route('tdrs.create', ['activite' => $id]) }}"><i aria-hidden="true" class="bi bi-file-earmark-plus"></i> Ajouter un TDR</a></li>@endif
                    @if ($u->peut('marches.gerer'))<li><a class="dropdown-item" href="{{ route('marches.create', ['activite' => $id]) }}"><i aria-hidden="true" class="bi bi-briefcase"></i> Ajouter un marché</a></li>@endif
                    @if ($u->peut('engagements.saisir', $ptba->direction_id))<li><a class="dropdown-item" href="{{ route('engagements.create', ['activite' => $id]) }}"><i aria-hidden="true" class="bi bi-pen"></i> Engager une dépense</a></li>@endif
                @endif
                @if ($modifiable)
                    @if ($activite)<li><a class="dropdown-item" href="{{ $fiche }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier et résultats attendus</a></li>
                    @else<li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modifier-{{ $id }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</button></li>@endif
                    <li><hr class="dropdown-divider"></li>
                    <li><form method="POST" action="{{ route('ptbas.elements.destroy', [$ptba, $id]) }}" data-confirm="Retirer « {{ $n->code }} » du PTBA ?">@csrf @method('DELETE')<button class="dropdown-item text-danger"><i aria-hidden="true" class="bi bi-trash"></i> Retirer</button></form></li>
                @endif
            </ul>
        </div>
    </div>
    @if ($repliable)
        <div class="collapse show" id="contenu-{{ $id }}">
            @foreach ($branche['executions'] as $x)
                <div class="element-execution {{ $x['annule'] ? 'text-muted' : '' }}" data-testid="execution-{{ $x['reference'] }}">
                    <div><i aria-hidden="true" class="bi bi-{{ $x['icone'] }}"></i> <span class="badge text-bg-light border">{{ $x['nature'] }}</span> <a href="{{ $x['url'] }}">{{ $x['reference'] }}</a> {{ $x['titre'] }}
                        <div class="niveau-chiffres"><span>Montant <strong>{{ Argent::format($x['base'], false) }}</strong></span>@if ($x['detail'])<span>{{ $x['detail'] }}</span>@endif @if ($x['annule'])<span class="badge text-bg-dark">Annulé</span>@endif</div></div>
                    <x-avancement :base="$x['base']" :engage="$x['suivi']['engage']" :mandate="$x['suivi']['mandate']" :paye="$x['suivi']['paye']" compact />
                    <div class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ $x['url'] }}"><i aria-hidden="true" class="bi bi-box-arrow-up-right"></i> Ouvrir</a></div>
                </div>
            @endforeach
            @if ($branche['enfants'])
                <div class="niveau-enfants">
                    @foreach ($branche['enfants'] as $enfant)
                        @include('ptbas.onglets.niveau', ['branche' => $enfant])
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
@if (! $activite && $modifiable)
    <x-modale :modale-id="'ajout-composante-'.$id" :titre="'Ajouter une composante dans '.$n->code" icone="folder-plus" :action="route('ptbas.elements.store', $ptba)" bouton="Ajouter" :caches="['type' => 'composante', 'parent_id' => $id]">
        @include('ptbas.champs-niveau', ['n' => null])
    </x-modale>
    <x-modale :modale-id="'budget-composante-'.$id" :titre="'Budget de la composante '.$n->code" icone="piggy-bank" :action="route('ptbas.elements.budget', [$ptba, $id])" methode="PUT" bouton="Enregistrer le budget">
        @if ($env)
            <p class="small text-muted mb-0">Réparti sur ses sous-composantes et activités : <strong>{{ Argent::format($env['reparti']) }}</strong> · TDR et marchés : <strong>{{ Argent::format($env['execution']) }}</strong>. Le budget ne peut pas être inférieur à ces montants.</p>
        @endif
        <x-champ nom="budget" libelle="Budget de la composante (FCFA)" type="montant" :valeur="$n->budget" requis col="col-12" />
    </x-modale>
    <x-modale :modale-id="'modifier-'.$id" :titre="'Modifier '.$n->code" :action="route('ptbas.elements.update', [$ptba, $id])" methode="PUT">
        @include('ptbas.champs-niveau', ['n' => $n])
    </x-modale>
@endif
