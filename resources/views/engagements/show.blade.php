<x-layouts.app :titre="'Engagement '.$e->reference" :fil="[($e->rattachement === 'ptba' ? 'Engagements' : 'Dépenses hors PTBA') => route('engagements.index', $e->rattachement === 'ptba' ? [] : ['rattachement' => 'hors_ptba'])]">
    <x-slot:actions>@can('audit.consulter')<a class="btn btn-sm btn-outline-secondary" href="{{ route('audit.dossier', $e) }}"><i aria-hidden="true" class="bi bi-signpost-split"></i> Parcours complet</a>@endcan</x-slot:actions>
    <div class="carte"><div class="carte-corps"><div class="d-flex justify-content-between flex-wrap gap-2"><x-statut :statut="$e->statut" data-testid="statut" />
        <x-actions-operation :op="$e" type="engagement" saisie="engagements.saisir" annulation="engagements.annuler" :edition="route('engagements.edit', $e)" /></div></div></div>
    <div class="row g-2 mb-3">
        <x-kpi libelle="Montant" :valeur="\App\Support\Argent::format($situation['montant'])" :detail="'Dégagé : '.\App\Support\Argent::format($situation['degage'])" />
        <x-kpi libelle="Mandaté" :valeur="\App\Support\Argent::format($situation['mandate'])" />
        <x-kpi libelle="Reste à mandater" :valeur="\App\Support\Argent::format($situation['reste_a_mandater'])" />
        <x-kpi libelle="Engagement net" :valeur="\App\Support\Argent::format($situation['net'])" />
    </div>
    <div class="row">
        <div class="col-lg-7">
            <x-carte titre="Informations">
                <dl class="fiche">
                    <dt>Objet</dt><dd>{{ $e->objet }}</dd><dt>Bénéficiaire</dt><dd>@if ($e->fournisseur)<a href="{{ route('fournisseurs.show', $e->fournisseur) }}">{{ $e->beneficiaire }}</a>@else{{ $e->beneficiaire }}@endif</dd>
                    <dt>Date</dt><dd>@date($e->date_engagement) · exercice {{ $e->exercice->annee }}</dd>
                    <dt>Rattachement</dt><dd>@if ($e->ptba)<a href="{{ route('ptbas.show', $e->ptba) }}">{{ $e->ptba->code }}</a>@else Hors PTBA — {{ $e->categorie?->libelle }}@endif</dd>
                    @if ($activite)<dt>Activité</dt><dd>{{ $activite->code }} — {{ $activite->libelle }}</dd>@endif
                    <dt>Ligne budgétaire</dt><dd>{{ $e->ligne->code }} — {{ $e->ligne->libelle }}</dd><dt>Source</dt><dd>{{ $e->source->code }} — {{ $e->source->libelle }}</dd>
                    <dt>Direction</dt><dd>{{ $e->direction?->libelle }}</dd>
                    <dt>PIP</dt><dd>{{ $e->inscrit_pip ? 'Inscrit — '.($e->rubriquePip?->libelle ?? 'sans rubrique') : 'Hors PIP' }}</dd>
                    @if ($e->tdr)<dt>TDR</dt><dd><a href="{{ route('tdrs.show', $e->tdr) }}">{{ $e->tdr->reference }}</a> — {{ $e->tdr->titre }}</dd>@endif
                    @if ($e->marche)<dt>Marché</dt><dd><a href="{{ route('marches.show', $e->marche) }}">{{ $e->marche->reference }}</a></dd>@endif
                    <dt>Saisi par</dt><dd>{{ $e->saisisseur->name }}</dd>
                    @if ($e->description)<dt>Description</dt><dd>{{ $e->description }}</dd>@endif
                </dl>
            </x-carte>
        </div>
        <div class="col-lg-5"><x-pieces :objet="$e" titre="Pièces justificatives" /></div>
    </div>
    <x-carte titre="Mandats" :corps="false">
        @if ($e->statut->value === 'valide' && \App\Support\Argent::positif($situation['reste_a_mandater']))
            <x-slot:actions>@can('mandatements.saisir', $e)<a class="btn btn-sm btn-primary" href="{{ route('mandatements.create', ['engagement_id' => $e->id]) }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Mandater</a>@endcan</x-slot:actions>
        @endif
        <table class="table table-sm"><tbody>
            @forelse ($e->mandatements as $m)<tr><td><a href="{{ route('mandatements.show', $m) }}">{{ $m->reference }}</a></td><td>@date($m->date_mandat)</td><td class="montant">@montant($m->montant)</td><td><x-statut :statut="$m->statut" /></td></tr>@empty<tr><td class="text-muted">Aucun mandat.</td></tr>@endforelse
        </tbody></table>
    </x-carte>
    <x-carte titre="Dégagements (libération du reliquat)">
        @foreach ($e->degagements as $d)
            <div class="border-bottom pb-2 mb-2">
                <div class="d-flex justify-content-between flex-wrap gap-2"><span><strong>{{ $d->reference }}</strong> · @montant($d->montant) · {{ $d->motif }} <x-statut :statut="$d->statut" /></span>
                    <x-actions-operation :op="$d" type="degagement" saisie="engagements.saisir" annulation="engagements.annuler" /></div>
            </div>
        @endforeach
        @if ($e->statut->value === 'valide' && \App\Support\Argent::positif($situation['reste_a_mandater']))
            @can('engagements.saisir', $e)
                <x-bouton-modale cible="preparer-degagement" icone="dash-circle" classe="btn btn-sm btn-outline-primary">Dégager un reliquat</x-bouton-modale>
                <x-modale modale-id="preparer-degagement" titre="Dégager un reliquat" icone="dash-circle" :action="route('engagements.degager', $e)" :caches="['jeton' => $jeton]">
                    <x-champ nom="montant" libelle="Montant à dégager" type="montant" requis />
                    <x-champ nom="motif" libelle="Motif" requis minlength="5" />
                </x-modale>
            @endcan
        @elseif ($e->degagements->isEmpty())
            <p class="text-muted small mb-0">Aucun dégagement.</p>
        @endif
    </x-carte>
</x-layouts.app>
