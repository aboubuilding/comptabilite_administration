<x-layouts.app :titre="'Parcours de la dépense '.$e->reference" :fil="['Parcours' => route('audit.parcours'), $e->reference => null]">
    <x-carte titre="1. Rattachement">
        <ol class="mb-0" data-testid="chemin">
            @if ($e->ptba)
                <li>PTBA {{ $e->ptba->code }} — {{ $e->ptba->intitule }} ({{ $e->ptba->direction->libelle }}, exercice {{ $e->exercice->annee }})</li>
                @foreach ($chemin as $n)<li>{{ $n->element->type === 'composante' ? 'Composante' : 'Activité' }} : {{ $n->code }} — {{ $n->libelle }}</li>@endforeach
            @else
                <li>Dépense hors PTBA — {{ $e->categorie?->libelle }} ({{ $e->direction?->libelle }}, exercice {{ $e->exercice->annee }})</li>
            @endif
            <li>Ligne {{ $e->ligne->code }} — {{ $e->ligne->libelle }}, source(s) {{ $e->codesSources() }} · PIP : {{ $e->inscrit_pip ? 'inscrit' : 'hors PIP' }}</li>
            @if ($e->marche)<li>Marché {{ $e->marche->reference }} — {{ $e->marche->objet }}</li>@endif
        </ol>
    </x-carte>
    <x-carte titre="2. Chaîne de la dépense" :corps="false">
        <p class="small text-muted px-3 mb-1">Circuit : {{ $e->circuitVersion->circuit->libelle }} — version {{ $e->circuitVersion->numero }}. <a href="{{ route('depenses.show', $e) }}">Ouvrir la dépense</a></p>
        <table class="table table-sm" data-testid="chaine"><thead><tr><th>N°</th><th>Phase</th><th>Nature</th><th>Date</th><th class="montant">Montant (FCFA)</th><th>Statut</th><th>Saisi par</th><th>Décision</th><th>Pièces</th></tr></thead><tbody>
        @foreach ($saisies as $o)
            <tr><td>{{ $o->id }}</td><td>{{ $o->phase->libelle }}</td><td>{{ \App\Models\Evenement::NATURES[$o->nature] }}@if ($o->motif)<div class="small text-muted">{{ $o->motif }}</div>@endif</td>
                <td>@date($o->date_evenement)</td>
                <td class="montant">@nombre($o->montant)@if ($o->enDevise())<div class="small text-muted">{{ \App\Support\Argent::formatDevise($o->montant_devise, $o->devise->code) }} × {{ \App\Support\Argent::formatCours($o->taux) }}</div>@endif</td><td><x-statut :statut="$o->statut" :libelles="\App\Models\Evenement::STATUTS" /></td>
                <td class="small">{{ $o->saisisseur?->name }}</td>
                <td class="small">{{ $o->validePar?->name }}{{ $o->valide_le ? ' — '.$o->valide_le->format('d/m/Y H:i') : '' }}</td>
                <td class="small">@foreach ($o->pieces()->get() as $p)<a href="{{ route('pieces.show', $p) }}">{{ $p->nom_original }}</a><br>@endforeach</td></tr>
        @endforeach
        </tbody></table>
    </x-carte>
    <x-carte titre="3. Journal chronologique" :corps="false">@include('audit.table', ['entrees' => $evenements])</x-carte>
</x-layouts.app>
