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

        <x-carte titre="Budget de l'activité : lignes et sources" :corps="false">
            @if ($modifiable)
                <x-slot:actions><a class="btn btn-sm btn-primary" href="{{ route('ptbas.lignes.create', [$ptba, 'activite' => $noeud->ptba_element_id]) }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Ajouter une ligne budgétaire</a></x-slot:actions>
            @endif
            <table class="table table-sm align-middle" data-testid="budget-activite">
                <thead><tr><th>Ligne</th><th class="montant">Coût prévu</th><th class="montant">Financé</th><th>Sources</th><th></th></tr></thead>
                <tbody>
                @forelse ($lignes as $c)
                    <tr><td><strong>{{ $c['cout']->ligne->code }}</strong> {{ $c['cout']->ligne->libelle }}</td><td class="montant">@nombre($c['cout']->cout_prevu)</td><td class="montant">@nombre(Argent::somme($c['credits']->pluck('montant')))</td>
                        <td class="small">@foreach ($c['credits'] as $x)<span class="badge text-bg-light border">{{ $sources[$x->source_id] }} : @nombre($x->montant)</span> @endforeach</td>
                        <td class="text-end">@if ($modifiable)<a class="btn btn-sm btn-outline-secondary" href="{{ route('ptbas.lignes.edit', [$ptba, $c['cout']->ligne_budgetaire_id]) }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</a>@endif</td></tr>
                @empty
                    <tr><td colspan="5" class="text-muted">Aucune ligne : cette activité n'est pas encore budgétée.</td></tr>
                @endforelse
                @if ($lignes->isNotEmpty())<tr class="total"><td>Budget</td><td class="montant" data-testid="budget-activite-total">@nombre(Argent::somme($lignes->pluck('cout.cout_prevu')))</td><td class="montant">@nombre(Argent::somme($lignes->flatMap(fn ($c) => $c['credits']->pluck('montant'))))</td><td colspan="2"></td></tr>@endif
                </tbody>
            </table>
        </x-carte>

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
    <x-pieces :objet="$noeud" titre="Pièces de l'élément" />
</x-layouts.app>
