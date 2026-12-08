@use('App\Support\Argent')
<x-layouts.app :titre="$noeud->code.' — '.$noeud->libelle" :fil="['PTBA' => route('ptbas.index'), $ptba->code => route('ptbas.show', [$ptba, 'version' => $version->id])]">
    @php $estActivite = $noeud->element->type === 'activite'; @endphp
    <x-slot:actions>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('ptbas.show', [$ptba, 'version' => $version->id]) }}"><i aria-hidden="true" class="bi bi-arrow-left"></i> Retour au PTBA</a>
        @if ($executable)
            @if (auth()->user()->peut('tdr.gerer', $ptba->direction_id))<a class="btn btn-sm btn-primary" href="{{ route('tdrs.create', ['activite' => $noeud->ptba_element_id]) }}"><i aria-hidden="true" class="bi bi-file-earmark-plus"></i> Ajouter un TDR</a>@endif
            @if (auth()->user()->peut('marches.gerer'))<a class="btn btn-sm btn-outline-primary" href="{{ route('marches.create', ['activite' => $noeud->ptba_element_id]) }}"><i aria-hidden="true" class="bi bi-briefcase"></i> Ajouter un marché</a>@endif
            @if (auth()->user()->peut('engagements.saisir', $ptba->direction_id))<a class="btn btn-sm btn-outline-primary" href="{{ route('engagements.create', ['activite' => $noeud->ptba_element_id]) }}"><i aria-hidden="true" class="bi bi-pen"></i> Engager une dépense</a>@endif
        @endif
    </x-slot:actions>
    <p><span class="badge text-bg-light border">{{ $estActivite ? 'Activité' : 'Composante' }}</span> {{ \App\Models\PtbaVersion::STATUTS[$version->statut] }}</p>

    @if ($modifiable && $estActivite)
        <form method="POST" action="{{ route('ptbas.elements.update', [$ptba, $noeud->ptba_element_id]) }}" class="row g-3 mb-2">
            @csrf @method('PUT')
            @include('ptbas.champs-element')
            <div class="col-12"><button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer l'activité</button></div>
        </form>
        <form method="POST" action="{{ route('ptbas.elements.destroy', [$ptba, $noeud->ptba_element_id]) }}" class="mb-3" data-confirm="Retirer cette activité du PTBA ?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i aria-hidden="true" class="bi bi-trash"></i> Retirer du PTBA</button></form>
    @else
        <x-carte titre="Fiche">
            @if ($modifiable)
                <x-slot:actions><x-bouton-modale cible="modifier-element" icone="pencil" classe="btn btn-sm btn-outline-primary">Modifier</x-bouton-modale></x-slot:actions>
            @endif
            <dl class="fiche">
                <dt>Description</dt><dd>{{ $noeud->description ?: '—' }}</dd>
                @if ($estActivite)
                    <dt>Période</dt><dd>@date($noeud->date_debut) → @date($noeud->date_fin)</dd><dt>Responsable</dt><dd>{{ $noeud->responsable?->name ?? '—' }}</dd>
                    <dt>Statut d'exécution</dt><dd>{{ \App\Models\ElementVersion::STATUTS_EXECUTION[$noeud->statut_execution] }}</dd>
                    <dt>PIP</dt><dd>{{ $noeud->inscrit_pip ? 'Inscrite' : 'Non inscrite' }}</dd>
                @elseif ($situationEnveloppe)
                    <dt>Budget de la composante</dt><dd>{{ $situationEnveloppe['budget'] === null ? 'à fixer' : Argent::format($situationEnveloppe['budget']) }}</dd>
                    <dt>Réparti (sous-composantes et activités)</dt><dd>@montant($situationEnveloppe['reparti'])</dd>
                    <dt>TDR et marchés</dt><dd>@montant($situationEnveloppe['execution'])</dd>
                @endif
            </dl>
        </x-carte>
        @if ($modifiable)
            <x-modale modale-id="modifier-element" :titre="'Modifier '.$noeud->code" :action="route('ptbas.elements.update', [$ptba, $noeud->ptba_element_id])" methode="PUT">
                @include('ptbas.champs-niveau', ['n' => $noeud])
            </x-modale>
        @endif
    @endif

    @if ($estActivite)
        <x-carte titre="Résultats attendus" :corps="false">
            @if ($modifiable)<x-slot:actions><x-bouton-modale cible="ajouter-resultat" icone="plus-lg">Ajouter un résultat attendu</x-bouton-modale></x-slot:actions>
            @endif
            <table class="table table-sm" data-testid="resultats-attendus">
                <thead><tr><th>Résultat attendu</th><th>Unité</th><th class="montant">Cible</th><th class="montant">Réalisé</th><th class="montant">Atteinte</th><th class="montant">Poids</th><th></th></tr></thead>
                <tbody>
                @forelse ($cibles as $c)
                    @php $realise = Argent::somme($c->indicateur->realisations->whereNull('annule_le')->pluck('quantite')); @endphp
                    <tr><td>{{ $c->indicateur->libelle }}</td><td>{{ $c->indicateur->unite }}</td><td class="montant">@nombre($c->cible)</td><td class="montant">@nombre($realise)</td>
                        <td class="montant">@taux(Argent::min(Argent::taux($realise, $c->cible) ?? '0', '100'))</td><td class="montant">@nombre($c->indicateur->poids)</td>
                        <td class="text-end">@if ($modifiable)<form method="POST" action="{{ route('ptbas.indicateurs.destroy', [$ptba, $noeud->ptba_element_id, $c->indicateur_id]) }}" data-confirm="Retirer ce résultat attendu ?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" aria-label="Retirer le résultat {{ $c->indicateur->libelle }}"><i aria-hidden="true" class="bi bi-trash"></i> Retirer</button></form>@endif</td></tr>
                @empty
                    <tr><td colspan="7" class="text-muted">Aucun résultat attendu.</td></tr>
                @endforelse
                </tbody>
            </table>
        </x-carte>
        @if ($modifiable)
            <x-modale modale-id="ajouter-resultat" titre="Ajouter un résultat attendu" icone="bullseye" :action="route('ptbas.indicateurs.store', [$ptba, $noeud->ptba_element_id])" bouton="Ajouter">
                <x-champ nom="libelle" libelle="Résultat attendu" requis />
                <x-champ nom="unite" libelle="Unité" requis />
                <x-champ nom="cible" libelle="Cible de l'année" type="montant" requis />
                <x-champ nom="poids" libelle="Poids dans l'activité" type="montant" valeur="1" />
            </x-modale>
            @foreach ($cibles as $c)
                @php $mois = ($programmations[$c->indicateur_id] ?? collect())->pluck('quantite', 'mois'); $s = $c->indicateur_id; @endphp
                <x-carte :titre="'Modifier et programmer : '.$c->indicateur->libelle">
                    <form method="POST" action="{{ route('ptbas.indicateurs.update', [$ptba, $noeud->ptba_element_id, $c->indicateur_id]) }}" class="row g-3">
                        @csrf @method('PUT')
                        <x-groupe titre="Résultat attendu et cible" icone="bullseye">
                            <x-champ nom="libelle" libelle="Résultat attendu" :valeur="$c->indicateur->libelle" requis :id="'res-libelle-'.$s" />
                            <x-champ nom="unite" libelle="Unité" :valeur="$c->indicateur->unite" requis :id="'res-unite-'.$s" />
                            <x-champ nom="valeur_reference" libelle="Valeur de référence" type="montant" :valeur="$c->valeur_reference" :id="'res-ref-'.$s" />
                            <x-champ nom="cible" libelle="Cible de l'année" type="montant" :valeur="$c->cible" requis :id="'res-cible-'.$s" />
                            <x-champ nom="poids" libelle="Poids" type="montant" :valeur="$c->indicateur->poids" :id="'res-poids-'.$s" />
                        </x-groupe>
                        <x-groupe titre="Programmation mensuelle" icone="calendar3">
                            @foreach (['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'] as $i => $m)
                                <div class="col-md-6"><label class="form-label small mb-1" for="m-{{ $s }}-{{ $i + 1 }}">{{ $m }}</label><input class="form-control form-control-sm" id="m-{{ $s }}-{{ $i + 1 }}" name="mois[{{ $i + 1 }}]" value="{{ $mois[$i + 1] ?? '' }}" inputmode="decimal"></div>
                            @endforeach
                        </x-groupe>
                        <div class="col-12"><button class="btn btn-sm btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Mettre à jour</button></div>
                    </form>
                </x-carte>
            @endforeach
        @endif

        @if ($executions)
            <x-carte titre="TDR et marchés de l'activité">
                @foreach ($executions as $x)
                    <div class="row g-2 align-items-center border-bottom py-2">
                        <div class="col-lg-5"><i aria-hidden="true" class="bi bi-{{ $x['icone'] }}"></i> <span class="badge text-bg-light border">{{ $x['nature'] }}</span> <a href="{{ $x['url'] }}">{{ $x['reference'] }}</a> {{ $x['titre'] }}<div class="small text-muted">Montant : @montant($x['base'])</div></div>
                        <div class="col-lg-7"><x-avancement :base="$x['base']" :engage="$x['suivi']['engage']" :mandate="$x['suivi']['mandate']" :paye="$x['suivi']['paye']" /></div>
                    </div>
                @endforeach
            </x-carte>
        @endif
    @endif

    {{-- Budget et exécution par source : crédits de l'activité, ou cumul (et répartition) de la composante. --}}
    @php
        $idsSources = array_unique(array_merge(array_keys($budgetSources), array_keys($parts ?? []), $executionSources->keys()->all()));
        $lignesSources = $sources->only($idsSources)->sortBy('code');
        $totalExec = fn (string $m) => Argent::somme($executionSources->pluck($m));
    @endphp
    <x-carte :titre="$estActivite ? 'Budget et exécution par source' : 'Répartition et exécution par source'" :corps="false">
        @if ($modifiable)
            <x-slot:actions>
                @if ($estActivite)
                    <x-bouton-modale cible="budget-activite" icone="calculator" data-testid="budgetiser">Budgétiser par source</x-bouton-modale>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('ptbas.activites.programmation', [$ptba, $noeud->ptba_element_id]) }}"><i aria-hidden="true" class="bi bi-calendar3"></i> Programmation financière</a>
                @else
                    <x-bouton-modale cible="repartition-composante" icone="bank" data-testid="repartir">Répartir par source</x-bouton-modale>
                    <form method="POST" action="{{ route('ptbas.composantes.financement.recalculer', [$ptba, $noeud->ptba_element_id]) }}" data-ajax
                          data-confirm="Remplacer la répartition par le cumul des activités, source par source ?">@csrf
                        <button class="btn btn-sm btn-outline-primary" data-testid="recalculer-repartition"><i aria-hidden="true" class="bi bi-arrow-repeat"></i> Recalculer depuis les activités</button></form>
                @endif
            </x-slot:actions>
        @endif
        <table class="table table-sm align-middle" data-testid="budget-sources">
            <thead><tr><th>Source</th>@if (! $estActivite)<th class="montant">Part fixée</th>@endif<th class="montant">{{ $estActivite ? 'Crédit' : 'Activités' }}</th>
                <th class="montant">Engagé</th><th class="montant">Mandaté</th><th class="montant">Décaissé</th><th class="montant">Taux de décaissement</th></tr></thead>
            <tbody>
            @forelse ($lignesSources as $s)
                @php $x = $executionSources[$s->id] ?? null; $b = $budgetSources[$s->id] ?? '0'; @endphp
                <tr><td><strong>{{ $s->code }}</strong> <span class="small text-muted">{{ $s->libelle }}</span></td>
                    @if (! $estActivite)<td class="montant">{{ $parts === null ? '—' : Argent::format($parts[$s->id] ?? '0', false) }}</td>@endif
                    <td class="montant">@nombre($b)</td><td class="montant">@nombre($x['engage'] ?? '0')</td><td class="montant">@nombre($x['mandate'] ?? '0')</td>
                    <td class="montant">@nombre($x['paye'] ?? '0')</td><td class="montant">@taux(Argent::taux($x['paye'] ?? '0', $b))</td></tr>
            @empty
                <tr><td colspan="7" class="text-muted">{{ $estActivite ? 'Activité non budgétée.' : 'Aucune activité budgétée.' }}</td></tr>
            @endforelse
            @if ($lignesSources->isNotEmpty())
                <tr class="total"><td>Total</td>@if (! $estActivite)<td class="montant">{{ $parts === null ? '—' : Argent::format(Argent::somme($parts), false) }}</td>@endif
                    <td class="montant" data-testid="budget-sources-total">@nombre(Argent::somme($budgetSources))</td><td class="montant">@nombre($totalExec('engage'))</td>
                    <td class="montant">@nombre($totalExec('mandate'))</td><td class="montant">@nombre($totalExec('paye'))</td>
                    <td class="montant">@taux(Argent::taux($totalExec('paye'), Argent::somme($budgetSources)))</td></tr>
            @endif
            </tbody>
        </table>
        @if ($estActivite)
            <p class="small px-3 mb-2">Budget de l'activité : <strong data-testid="budget-activite-total">@montant($cout ?? '0')</strong>
                @if ($cout !== null && ! Argent::egal($cout, Argent::somme($budgetSources))) · non financé : <strong>@montant(Argent::moins($cout, Argent::somme($budgetSources)))</strong>@endif</p>
            @if ($programmationFinanciere->isNotEmpty())
                <div class="px-3 pb-2 small" data-testid="programmation-financiere">Programmation financière :
                    @foreach ($programmationFinanciere->sortKeys() as $m => $montant)<span class="badge text-bg-light border">{{ \App\Support\Mois::COURTS[$m] }} @nombre($montant)</span> @endforeach</div>
            @endif
        @endif
    </x-carte>
    @if ($modifiable && $estActivite)
        <x-modale modale-id="budget-activite" :titre="'Budget de l\'activité '.$noeud->code" icone="calculator" :action="route('ptbas.activites.budget', [$ptba, $noeud->ptba_element_id])"
                  methode="PUT" bouton="Enregistrer le budget" :ouvrir="request('modale') === 'budget'" ajax>
            <x-groupe titre="Budget de l'activité" icone="calculator">
                <x-champ nom="cout" libelle="Budget (FCFA)" type="montant" :valeur="$cout" aide="Vide : la somme des crédits." />
            </x-groupe>
            <x-groupe titre="Crédits par source" icone="bank" :aide="$partsParent !== null ? 'La composante est répartie par source : chaque crédit reste dans le disponible indiqué.' : null">
                @foreach ($sourcesSaisie as $s)
                    @php
                        $actuel = $budgetSources[$s->id] ?? '0';
                        $aide = $partsParent === null ? null
                            : 'Disponible dans la composante : '.Argent::format(Argent::moins($partsParent[$s->id] ?? '0', Argent::moins($cumulParent[$s->id] ?? '0', $actuel)));
                    @endphp
                    <x-champ :nom="'credits['.$s->id.']'" :libelle="$s->code.' — '.$s->libelle" type="montant" :valeur="$budgetSources[$s->id] ?? null" :aide="$aide" />
                @endforeach
            </x-groupe>
        </x-modale>
    @endif
    @if ($modifiable && ! $estActivite)
        <x-modale modale-id="repartition-composante" :titre="'Répartition par source de '.$noeud->code" icone="bank" :action="route('ptbas.composantes.financement', [$ptba, $noeud->ptba_element_id])"
                  methode="PUT" bouton="Enregistrer la répartition" :ouvrir="request('modale') === 'repartition'" ajax>
            <p class="small text-muted mb-0">Le budget de la composante devient la somme des parts ; ses activités ne peuvent pas dépasser, source par source, la part fixée.
                Toutes les parts vides suppriment la répartition.</p>
            @foreach ($sourcesSaisie as $s)
                <x-champ :nom="'parts['.$s->id.']'" :libelle="$s->code.' — '.$s->libelle" type="montant" :valeur="$parts[$s->id] ?? null"
                         :aide="'Activités : '.Argent::format($budgetSources[$s->id] ?? '0')" />
            @endforeach
        </x-modale>
    @endif
    <x-pieces :objet="$noeud" titre="Pièces de l'élément" />
</x-layouts.app>
