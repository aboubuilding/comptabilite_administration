@use('App\Models\Circuit')
@use('App\Models\CircuitPhase')
@use('App\Models\CircuitVersion')
@use('App\Support\Pieces')
<x-layouts.app :titre="$circuit->code.' — '.$circuit->libelle" :fil="['Circuits de la dépense' => route('circuits.index'), $circuit->code => null]">
    @php $gerer = auth()->user()->can('gerer', Circuit::class); $brouillon = $versions->firstWhere('statut', 'brouillon'); $publiee = $versions->firstWhere('statut', 'publiee'); @endphp
    <x-slot:actions>
        @if ($gerer)
            <x-bouton-modale cible="modifier-circuit" icone="pencil" classe="btn btn-sm btn-outline-secondary">Modifier</x-bouton-modale>
            @if (! $circuit->actif && $publiee)
                <form method="POST" action="{{ route('circuits.activer', $circuit) }}" data-ajax data-confirm="Rendre ce circuit actif pour les {{ mb_strtolower(Circuit::PORTEES[$circuit->portee]) }} ? Le circuit actif actuel deviendra inactif.">@csrf<button class="btn btn-sm btn-outline-success"><i aria-hidden="true" class="bi bi-toggle-on"></i> Rendre actif</button></form>
            @endif
            @if (! $brouillon)
                <form method="POST" action="{{ route('circuits.versions.store', $circuit) }}" data-ajax>@csrf<button class="btn btn-sm btn-primary" data-testid="nouvelle-version"><i aria-hidden="true" class="bi bi-files"></i> Nouvelle version</button></form>
            @endif
        @endif
    </x-slot:actions>

    <div class="carte"><div class="carte-corps d-flex flex-wrap gap-3 align-items-center">
        @if ($circuit->actif)<span class="badge text-bg-success" data-testid="etat-circuit">Actif</span>@else<span class="badge text-bg-light border" data-testid="etat-circuit">Inactif</span>@endif
        <span><i aria-hidden="true" class="bi bi-signpost-2"></i> {{ Circuit::PORTEES[$circuit->portee] }}</span>
        <span>Version en vigueur : {{ $publiee ? 'v'.$publiee->numero : 'aucune' }}</span>
        @if ($circuit->description)<span class="small text-muted">{{ $circuit->description }}</span>@endif
    </div></div>

    <ul class="nav nav-pills mb-3" data-testid="versions">
        @foreach ($versions as $v)
            <li class="nav-item"><a class="nav-link {{ $version && $v->id === $version->id ? 'active' : '' }}" href="{{ route('circuits.show', [$circuit, 'version' => $v->id]) }}">v{{ $v->numero }} · {{ CircuitVersion::STATUTS[$v->statut] }}</a></li>
        @endforeach
    </ul>

    @if ($version)
        <x-carte :titre="'Version '.$version->numero.' — '.CircuitVersion::STATUTS[$version->statut]" :corps="false">
            <div class="px-3 pt-2 small text-muted">
                @if ($version->statut === 'publiee')Publiée le @date($version->publiee_le){{ $version->publiePar ? ' par '.$version->publiePar->name : '' }}. Elle ne se modifie plus.
                @elseif ($version->statut === 'retiree')Retirée le @date($version->retiree_le) ; les dépenses lancées sous cette version la gardent.
                @else Brouillon : modifiable jusqu'à sa publication. @endif
            </div>
            <x-organigramme class="border-bottom" data-testid="organigramme" :etapes="$version->phases->map(fn ($p) => [
                'titre' => $p->ordre.'. '.$p->libelle, 'className' => 'phase-faite',
                'lignes' => array_values(array_filter([
                    CircuitPhase::TYPES[$p->type],
                    $p->validation_requise ? 'Validation requise' : null,
                    $p->pieces_requises ? 'Pièces : '.collect($p->pieces_requises)->map(fn ($c) => Pieces::CATEGORIES[$c] ?? $c)->implode(', ') : null,
                ])),
                'modale' => $gerer && $version->modifiable() ? 'phase-'.$p->id : null,
            ])->all()" />
            <table class="table align-middle mb-0" data-testid="phases">
                <thead><tr><th>Ordre</th><th>Phase</th><th>Type</th><th>Validation</th><th>Pièces exigées</th>@if ($gerer && $version->modifiable())<th class="text-end">Actions</th>@endif</tr></thead>
                <tbody>
                @foreach ($version->phases as $p)
                    <tr data-testid="phase-{{ $p->ordre }}"><td>{{ $p->ordre }}</td><td class="fw-bold">{{ $p->libelle }}</td><td>{{ CircuitPhase::TYPES[$p->type] }}</td>
                        <td>@if ($p->validation_requise)<span class="badge text-bg-warning">Requise</span>@else<span class="text-muted">Non</span>@endif</td>
                        <td class="small">{{ collect($p->pieces_requises ?? [])->map(fn ($c) => Pieces::CATEGORIES[$c] ?? $c)->implode(', ') ?: '—' }}</td>
                        @if ($gerer && $version->modifiable())
                            <td class="text-end text-nowrap">
                                <x-bouton-modale cible="phase-{{ $p->id }}" icone="pencil" classe="btn btn-sm btn-outline-secondary">Modifier</x-bouton-modale>
                                <form class="d-inline" method="POST" action="{{ route('circuits.phases.deplacer', [$circuit, $p]) }}" data-ajax>@csrf<input type="hidden" name="sens" value="haut"><button class="btn btn-sm btn-outline-secondary" title="Monter" aria-label="Monter {{ $p->libelle }}"><i aria-hidden="true" class="bi bi-arrow-up"></i></button></form>
                                <form class="d-inline" method="POST" action="{{ route('circuits.phases.deplacer', [$circuit, $p]) }}" data-ajax>@csrf<input type="hidden" name="sens" value="bas"><button class="btn btn-sm btn-outline-secondary" title="Descendre" aria-label="Descendre {{ $p->libelle }}"><i aria-hidden="true" class="bi bi-arrow-down"></i></button></form>
                                <form class="d-inline" method="POST" action="{{ route('circuits.phases.destroy', [$circuit, $p]) }}" data-ajax data-confirm="Retirer la phase « {{ $p->libelle }} » de ce brouillon ?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" title="Retirer" aria-label="Retirer {{ $p->libelle }}"><i aria-hidden="true" class="bi bi-trash"></i></button></form>
                            </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </x-carte>

        @if ($gerer && $version->modifiable())
            @foreach ($anomalies as $a)<div class="alert alert-warning py-1 small" data-testid="anomalie"><i aria-hidden="true" class="bi bi-exclamation-triangle"></i> {{ $a }}</div>@endforeach
            <div class="d-flex flex-wrap gap-2 mb-3">
                <x-bouton-modale cible="ajouter-phase" icone="plus-circle" classe="btn btn-outline-primary">Ajouter une phase</x-bouton-modale>
                <form method="POST" action="{{ route('circuits.versions.publier', [$circuit, $version]) }}" data-ajax data-confirm="Publier la version {{ $version->numero }} ? Elle ne se modifiera plus{{ $publiee ? ' et remplacera la version '.$publiee->numero.' pour les nouvelles dépenses' : '' }}.">@csrf<button class="btn btn-success" @disabled($anomalies !== [])><i aria-hidden="true" class="bi bi-send-check"></i> Publier la version {{ $version->numero }}</button></form>
                @if ($versions->count() > 1)
                    <form method="POST" action="{{ route('circuits.versions.destroy', [$circuit, $version]) }}" data-ajax data-confirm="Abandonner ce brouillon ? Ses phases seront effacées.">@csrf @method('DELETE')<button class="btn btn-outline-danger"><i aria-hidden="true" class="bi bi-x-circle"></i> Abandonner le brouillon</button></form>
                @endif
            </div>

            @php $phaseModale = function ($id, $titre, $action, $methode, $p = null) { return compact('id', 'titre', 'action', 'methode', 'p'); }; @endphp
            @foreach (array_merge([$phaseModale('ajouter-phase', 'Ajouter une phase', route('circuits.phases.store', [$circuit, $version]), 'POST')],
                $version->phases->map(fn ($p) => $phaseModale('phase-'.$p->id, 'Modifier la phase « '.$p->libelle.' »', route('circuits.phases.update', [$circuit, $p]), 'PUT', $p))->all()) as $m)
                <x-modale :modale-id="$m['id']" :titre="$m['titre']" icone="signpost-2" :action="$m['action']" :methode="$m['methode']" ajax>
                    <div class="col-12"><h3 class="h6 text-muted">Phase</h3></div>
                    <x-champ nom="libelle" libelle="Libellé" :valeur="$m['p']?->libelle" requis />
                    <x-champ nom="type" libelle="Type" :options="CircuitPhase::TYPES" :valeur="$m['p']?->type" requis />
                    <div class="col-12"><h3 class="h6 text-muted">Contrôle</h3></div>
                    <x-champ nom="validation_requise" libelle="Validation nécessaire (l'auteur d'une saisie ne la valide pas)" type="checkbox" :valeur="$m['p']?->validation_requise ? 1 : null" col="col-12" />
                    <fieldset class="col-12"><legend class="form-label fs-6">Pièces exigées</legend>
                        @foreach (Pieces::CATEGORIES as $code => $libelle)
                            <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="pieces_requises[]" value="{{ $code }}" id="{{ $m['id'] }}-piece-{{ $code }}" @checked(in_array($code, $m['p']?->pieces_requises ?? [], true))><label class="form-check-label" for="{{ $m['id'] }}-piece-{{ $code }}">{{ $libelle }}</label></div>
                        @endforeach
                    </fieldset>
                </x-modale>
            @endforeach
        @endif
    @endif

    @if ($gerer)
        <x-modale modale-id="modifier-circuit" titre="Modifier le circuit" icone="pencil" :action="route('circuits.update', $circuit)" methode="PUT" ajax>
            <x-champ nom="libelle" libelle="Libellé" :valeur="$circuit->libelle" requis col="col-12" />
            <x-champ nom="description" libelle="Description" type="textarea" :valeur="$circuit->description" col="col-12" />
        </x-modale>
    @endif
</x-layouts.app>
