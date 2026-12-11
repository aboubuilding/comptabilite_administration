@php
    use App\Models\Evenement;
    use App\Services\Execution\DepenseService;
    use App\Support\Argent;
    $u = auth()->user();
    $ecriture = ! \App\Support\Tenancy\Tenant::lectureSeule();
    $dir = $op->direction_id;
    $premiere = $phases->first()['phase'];
    $ventilee = $parSource->count() > 1;
    // Étapes de l'organigramme : couleur selon l'avancement, un clic ouvre la saisie de la phase.
    $etapes = $phases->map(function ($p) use ($premiere, $ecriture, $u, $dir) {
        $ph = $p['phase'];
        $ouverte = $ph->id === $premiere->id || Argent::positif($p['saisissable']);
        $enAttente = ! Argent::egal($p['attente'], 0);

        return [
            'titre' => $ph->ordre.'. '.$ph->libelle,
            'classe' => $enAttente ? 'phase-attente' : (Argent::positif($p['valide']) && ($p['saisissable'] === null || ! Argent::positif($p['saisissable'])) ? 'phase-faite' : ($ouverte ? 'phase-ouverte' : 'phase-vide')),
            'lignes' => array_values(array_filter([
                'Validé : '.Argent::format($p['valide']),
                $enAttente ? 'En attente : '.Argent::format($p['attente']) : null,
                $p['saisissable'] !== null && Argent::positif($p['saisissable']) ? 'Reste à saisir : '.Argent::format($p['saisissable']) : null,
                $ph->validation_requise ? 'Validation requise' : null,
            ])),
            'modale' => $ecriture && $ouverte && $u->peut(DepenseService::permission($ph, 'saisir'), $dir) ? 'saisir-phase-'.$ph->id : null,
        ];
    })->map(fn ($e) => $e + ['className' => $e['classe']]);
@endphp
<x-layouts.app :titre="'Dépense '.$op->reference" :fil="['Dépenses' => route('depenses.index', $op->rattachement === 'ptba' ? [] : ['rattachement' => 'hors_ptba'])]">
    <x-slot:actions>
        @if ($ecriture)@can('engagements.saisir', $op)<x-bouton-modale cible="modifier-depense" icone="pencil" classe="btn btn-sm btn-outline-secondary">Modifier les informations</x-bouton-modale>@endcan @endif
        @can('audit.consulter')<a class="btn btn-sm btn-outline-secondary" href="{{ route('audit.dossier', $op) }}"><i aria-hidden="true" class="bi bi-signpost-split"></i> Parcours complet</a>@endcan
    </x-slot:actions>

    <x-carte titre="Circuit de la dépense">
        <x-organigramme :etapes="$etapes->all()" data-testid="organigramme" />
    </x-carte>

    <x-carte titre="Financement par source" :corps="false">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" data-testid="par-source">
                <thead><tr><th>Source</th>@foreach ($phases as $p)<th class="montant">{{ $p['phase']->libelle }} (validé)</th>@endforeach<th class="montant" title="Crédits − décaissé (en attente compris)">Disponible de la ligne</th></tr></thead>
                <tbody>
                @foreach ($parSource as $s)
                    <tr data-testid="source-{{ $s['source']->code }}"><td><strong>{{ $s['source']->code }}</strong> <span class="small text-muted">{{ $s['source']->libelle }}</span></td>
                        @foreach ($s['phases'] as $p)<td class="montant">@nombre($p['valide'])@unless (Argent::egal($p['attente'], 0))<div class="small text-muted">en attente : @nombre($p['attente'])</div>@endunless</td>@endforeach
                        <td class="montant">@nombre($s['disponible'])</td></tr>
                @endforeach
                </tbody>
                @if ($ventilee)<tfoot class="fw-bold"><tr><td>Total</td>@foreach ($phases as $p)<td class="montant">@nombre($p['valide'])</td>@endforeach<td class="montant">@nombre(Argent::somme($parSource->pluck('disponible')))</td></tr></tfoot>@endif
            </table>
        </div>
    </x-carte>

    <x-carte titre="Phases du circuit" :corps="false">
        <table class="table table-sm align-middle" data-testid="phases">
            <thead><tr><th>Phase</th><th>Validation</th><th>Pièces exigées</th><th class="montant">Validé</th><th class="montant">En attente</th><th class="montant">Reste saisissable</th><th></th></tr></thead>
            <tbody>
            @foreach ($phases as $p)
                @php
                    $ph = $p['phase'];
                    $ouverte = $ph->id === $premiere->id || Argent::positif($p['saisissable']);
                    $peut = $ecriture && $u->peut(DepenseService::permission($ph, 'saisir'), $dir);
                @endphp
                <tr data-testid="phase-{{ $ph->ordre }}"><td class="fw-bold">{{ $ph->ordre }}. {{ $ph->libelle }} <span class="small text-muted">({{ \App\Models\CircuitPhase::TYPES[$ph->type] }})</span></td>
                    <td>{{ $ph->validation_requise ? 'Requise' : '—' }}</td>
                    <td class="small">{{ collect($ph->pieces_requises ?? [])->map(fn ($c) => \App\Support\Pieces::CATEGORIES[$c] ?? $c)->join(', ') ?: '—' }}</td>
                    <td class="montant">@nombre($p['valide'])</td><td class="montant">@nombre($p['attente'])</td>
                    <td class="montant">{{ $p['saisissable'] === null ? 'selon le disponible' : Argent::format($p['saisissable'], false) }}</td>
                    <td class="text-end">@if ($peut && $ouverte)<x-bouton-modale :cible="'saisir-phase-'.$ph->id" icone="plus-lg" :data-testid="'saisir-'.$ph->ordre">Saisir</x-bouton-modale>@endif</td></tr>
            @endforeach
            </tbody>
        </table>
    </x-carte>

    <x-carte titre="Saisies" :corps="false">
        <table class="table table-sm align-middle" data-testid="evenements">
            <thead><tr><th>N°</th><th>Phase</th><th>Nature</th><th>Source</th><th>Date</th><th class="montant">Montant (FCFA)</th><th>Statut</th><th>Saisi par</th><th>Détails</th><th></th></tr></thead>
            <tbody>
            @forelse ($evenements as $ev)
                @php
                    $enAttente = $ev->statut === 'en_attente';
                    $auteur = $ev->saisi_par === $u->id;
                    $corrigeable = $ecriture && $ev->nature === 'realisation' && $ev->statut === 'valide' && $u->peut(DepenseService::permission($ev, 'annuler'), $dir)
                        && $evenements->where('evenement_origine_id', $ev->id)->where('statut', 'en_attente')->isEmpty();
                @endphp
                <tr data-testid="evenement-{{ $ev->id }}"><td>{{ $ev->id }}</td><td>{{ $ev->phase->libelle }}</td>
                    <td>{{ Evenement::NATURES[$ev->nature] }}@if ($ev->evenement_origine_id) <span class="small text-muted">de n° {{ $ev->evenement_origine_id }}</span>@endif</td>
                    <td>{{ $ev->source->code }}@if ($ev->groupe && $ev->rang > 0)<div class="small text-muted">saisie avec le n° {{ $evenements->where('groupe', $ev->groupe)->first()->id }}</div>@endif</td>
                    <td>@date($ev->date_evenement)</td><td class="montant">@nombre($ev->montant)
                        @if ($ev->enDevise())<div class="small text-muted" data-testid="devise-{{ $ev->id }}">{{ Argent::formatDevise($ev->montant_devise, $ev->devise->code) }} × {{ Argent::formatCours($ev->taux) }}</div>@endif
                        @if ($ev->nature === 'realisation' && isset($nets[$ev->id]) && ! Argent::egal($nets[$ev->id], $ev->montant))<div class="small text-muted">net : @nombre($nets[$ev->id])</div>@endif</td>
                    <td><x-statut :statut="$ev->statut" :libelles="Evenement::STATUTS" />@if ($ev->validePar)<div class="small text-muted">{{ $ev->statut === 'rejete' ? 'Rejeté' : 'Validé' }} par {{ $ev->validePar->name }}</div>@endif</td>
                    <td class="small">{{ $ev->saisisseur->name }}</td>
                    <td class="small">
                        @if ($ev->compte){{ $ev->compte->code }} · {{ Evenement::MODES_PAIEMENT[$ev->mode_paiement] ?? '' }} {{ $ev->reference_transaction }}<br>@endif
                        @if ($ev->facture)Facture {{ $ev->facture->numero }}<br>@endif
                        @if ($ev->service_fait_le)Service fait le @date($ev->service_fait_le)<br>@endif
                        @if ($ev->motif)Motif : {{ $ev->motif }}<br>@endif
                        @if ($ev->motif_rejet)<span class="text-danger">Rejet : {{ $ev->motif_rejet }}</span><br>@endif
                        {{ $ev->observations }}
                    </td>
                    <td class="text-end text-nowrap">
                        @if ($ecriture && $enAttente && $ev->rang === 0 && ! $auteur && $u->peut('depenses.valider', $dir))
                            <form class="d-inline" method="POST" action="{{ route('evenements.decider', [$ev, 'valider']) }}" data-ajax data-confirm="Valider cette saisie ? Elle comptera dès maintenant.">@csrf<button class="btn btn-sm btn-success" data-testid="valider-{{ $ev->id }}"><i aria-hidden="true" class="bi bi-check2-circle"></i> Valider</button></form>
                            <x-bouton-modale :cible="'rejeter-'.$ev->id" icone="x-octagon" classe="btn btn-sm btn-outline-danger">Rejeter</x-bouton-modale>
                        @endif
                        @if ($ecriture && $enAttente && $ev->rang === 0 && $auteur)
                            @if ($ev->nature === 'realisation')<x-bouton-modale :cible="'modifier-'.$ev->id" icone="pencil" classe="btn btn-sm btn-outline-secondary">Modifier</x-bouton-modale>@endif
                            <form class="d-inline" method="POST" action="{{ route('evenements.decider', [$ev, 'retirer']) }}" data-ajax data-confirm="Retirer cette saisie ? Elle restera tracée, sans effet.">@csrf<button class="btn btn-sm btn-outline-secondary"><i aria-hidden="true" class="bi bi-arrow-counterclockwise"></i> Retirer</button></form>
                        @endif
                        @if ($corrigeable)
                            <x-bouton-modale :cible="'rectifier-'.$ev->id" icone="pencil-square" classe="btn btn-sm btn-outline-secondary" :data-testid="'rectifier-'.$ev->id">Rectifier</x-bouton-modale>
                            @if (Argent::positif($nets[$ev->id]))<x-bouton-modale :cible="'annuler-'.$ev->id" icone="slash-circle" classe="btn btn-sm btn-outline-danger" :data-testid="'annuler-'.$ev->id">Annuler</x-bouton-modale>@endif
                        @endif
                    </td></tr>
            @empty
                <tr><td colspan="10" class="text-muted">Aucune saisie.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>

    <div class="row">
        <div class="col-lg-7">
            <x-carte titre="Informations">
                <dl class="fiche">
                    <dt>Objet</dt><dd>{{ $op->objet }}</dd>
                    <dt>Bénéficiaire</dt><dd>@if ($op->fournisseur)<a href="{{ route('fournisseurs.show', $op->fournisseur) }}">{{ $op->beneficiaire }}</a>@elseif ($op->beneficiaire_id && auth()->user()->peut('fournisseurs.consulter'))<a href="{{ route('beneficiaires.show', $op->beneficiaire_id) }}">{{ $op->beneficiaire }}</a>@else{{ $op->beneficiaire }}@endif</dd>
                    <dt>Circuit</dt><dd>{{ $op->circuitVersion->circuit->libelle }} — version {{ $op->circuitVersion->numero }}</dd>
                    <dt>Exercice</dt><dd>{{ $op->exercice->annee }}</dd>
                    <dt>Rattachement</dt><dd>@if ($op->ptba)<a href="{{ route('ptbas.show', $op->ptba) }}">{{ $op->ptba->code }}</a>@else Hors PTBA — {{ $op->categorie?->libelle }}@endif</dd>
                    @if ($activite)<dt>Activité</dt><dd>{{ $activite->code }} — {{ $activite->libelle }}</dd>@endif
                    <dt>Ligne budgétaire</dt><dd>{{ $op->ligne->code }} — {{ $op->ligne->libelle }}</dd><dt>{{ $ventilee ? 'Sources' : 'Source' }}</dt><dd>{{ $parSource->map(fn ($s) => $s['source']->code.' — '.$s['source']->libelle)->implode(' ; ') }}</dd>
                    <dt>Direction</dt><dd>{{ $op->direction?->libelle }}</dd>
                    <dt>PIP</dt><dd>{{ $op->inscrit_pip ? 'Inscrit — '.($op->rubriquePip?->libelle ?? 'sans rubrique') : 'Hors PIP' }}</dd>
                    @if ($op->tdr)<dt>TDR</dt><dd><a href="{{ route('tdrs.show', $op->tdr) }}">{{ $op->tdr->reference }}</a> — {{ $op->tdr->titre }}</dd>@endif
                    @if ($op->marche)<dt>Marché</dt><dd><a href="{{ route('marches.show', $op->marche) }}">{{ $op->marche->reference }}</a></dd>@endif
                    <dt>Créée par</dt><dd>{{ $op->createur->name }} le {{ $op->created_at->format('d/m/Y') }}</dd>
                    @if ($op->description)<dt>Description</dt><dd>{{ $op->description }}</dd>@endif
                </dl>
            </x-carte>
        </div>
        <div class="col-lg-5">
            @foreach ($evenements->where('nature', 'realisation')->where('rang', 0) as $ev)
                <x-pieces :objet="$ev" :titre="'Pièces — saisie n° '.$ev->id.' ('.$ev->phase->libelle.')'" :categories="\App\Support\Pieces::CATEGORIES" />
            @endforeach
        </div>
    </div>

    {{-- Fenêtres modales --}}
    @if ($ecriture)
        @can('engagements.saisir', $op)
            <x-modale modale-id="modifier-depense" titre="Modifier les informations" icone="pencil" :action="route('depenses.update', $op)" methode="PUT" ajax>
                <x-champ nom="objet" libelle="Objet" :valeur="$op->objet" requis />
                @unless ($op->fournisseur_id || $op->beneficiaire_id)<x-champ nom="beneficiaire" libelle="Bénéficiaire" :valeur="$op->beneficiaire" />@endunless
                <x-champ nom="description" libelle="Description" type="textarea" :valeur="$op->description" col="col-12" />
            </x-modale>
        @endcan
        @foreach ($phases as $p)
            @php $ph = $p['phase']; @endphp
            @if ($u->peut(DepenseService::permission($ph, 'saisir'), $dir))
                <x-modale :modale-id="'saisir-phase-'.$ph->id" :titre="'Saisir : '.$ph->libelle" icone="plus-lg" :action="route('depenses.saisir', [$op, $ph])" fichiers ajax :caches="['jeton' => (string) \Illuminate\Support\Str::uuid()]">
                    @if ($ph->validation_requise)<p class="small text-muted col-12 mb-0">Cette phase exige une validation : la saisie comptera une fois validée par un autre utilisateur.</p>@endif
                    @include('depenses._saisie', ['phase' => $ph, 'parts' => $ventilee ? $parSource->map(function ($s) use ($ph) {
                        $reste = $s['phases']->first(fn ($p) => $p['phase']->id === $ph->id)['saisissable'];

                        return ['source' => $s['source'], 'aide' => $reste === null ? 'Disponible : '.Argent::format($s['disponible']) : 'Reste saisissable : '.Argent::format($reste)];
                    }) : null])
                </x-modale>
            @endif
        @endforeach
        @foreach ($evenements as $ev)
            @if ($ev->statut === 'en_attente' && $ev->saisi_par !== $u->id && $u->peut('depenses.valider', $dir))
                <x-modale :modale-id="'rejeter-'.$ev->id" titre="Rejeter la saisie" icone="x-octagon" :action="route('evenements.decider', [$ev, 'rejeter'])" bouton="Rejeter" couleur="danger" ajax>
                    <x-champ nom="motif" libelle="Motif du rejet" requis minlength="5" col="col-12" />
                </x-modale>
            @endif
            @if ($ev->statut === 'en_attente' && $ev->saisi_par === $u->id && $ev->nature === 'realisation')
                <x-modale :modale-id="'modifier-'.$ev->id" titre="Modifier la saisie en attente" icone="pencil" :action="route('evenements.update', $ev)" methode="PUT" fichiers ajax>
                    @include('depenses._saisie', ['phase' => $ev->phase, 'ev' => $ev, 'parts' => $ev->groupe
                        ? $evenements->where('groupe', $ev->groupe)->map(fn ($m) => ['source' => $m->source, 'montant' => $m->montant_devise]) : null])
                </x-modale>
            @endif
            @if ($ev->nature === 'realisation' && $ev->statut === 'valide' && $u->peut(DepenseService::permission($ev, 'annuler'), $dir))
                <x-modale :modale-id="'rectifier-'.$ev->id" :titre="'Rectifier la saisie n° '.$ev->id" icone="pencil-square" :action="route('evenements.corriger', [$ev, 'rectification'])" ajax :caches="['jeton' => (string) \Illuminate\Support\Str::uuid()]">
                    <p class="small text-muted col-12 mb-0">Montant actuel : {{ Argent::formatDevise($netsDevise[$ev->id], $ev->devise->code) }}@if ($ev->enDevise()) (au taux de {{ Argent::formatCours($ev->taux) }}, soit @montant($nets[$ev->id]))@endif.
                        La rectification est datée et motivée ; l'original reste inchangé.</p>
                    <x-champ nom="montant" :libelle="'Nouveau montant ('.($ev->enDevise() ? $ev->devise->code : 'FCFA').')'" type="montant" requis />
                    <x-champ nom="date_evenement" libelle="Date de la rectification" type="date" :valeur="today()" requis />
                    <x-champ nom="motif" libelle="Motif" requis minlength="5" col="col-12" />
                </x-modale>
                <x-modale :modale-id="'annuler-'.$ev->id" :titre="'Annuler la saisie n° '.$ev->id" icone="slash-circle" :action="route('evenements.corriger', [$ev, 'annulation'])" bouton="Confirmer l'annulation" couleur="danger" ajax :caches="['jeton' => (string) \Illuminate\Support\Str::uuid()]">
                    <p class="small text-muted col-12 mb-0">L'annulation porte sur @montant($nets[$ev->id]) ; elle compte à sa propre date et la saisie reste visible.</p>
                    <x-champ nom="date_evenement" libelle="Date de l'annulation" type="date" :valeur="today()" requis />
                    <x-champ nom="motif" libelle="Motif d'annulation" requis minlength="5" />
                </x-modale>
            @endif
        @endforeach
    @endif
</x-layouts.app>
