<x-layouts.app :titre="'Parcours de la dépense '.$e->reference" :fil="['Parcours' => route('audit.parcours'), $e->reference => null]">
    <x-carte titre="1. Rattachement">
        <ol class="mb-0" data-testid="chemin">
            @if ($e->ptba)
                <li>PTBA {{ $e->ptba->code }} — {{ $e->ptba->intitule }} ({{ $e->ptba->direction->libelle }}, exercice {{ $e->exercice->annee }})</li>
                @foreach ($chemin as $n)<li>{{ $n->element->type === 'composante' ? 'Composante' : 'Activité' }} : {{ $n->code }} — {{ $n->libelle }}</li>@endforeach
            @else
                <li>Dépense hors PTBA — {{ $e->categorie?->libelle }} ({{ $e->direction?->libelle }}, exercice {{ $e->exercice->annee }})</li>
            @endif
            <li>Ligne {{ $e->ligne->code }} — {{ $e->ligne->libelle }}, source {{ $e->source->code }} · PIP : {{ $e->inscrit_pip ? 'inscrit' : 'hors PIP' }}</li>
            @if ($e->marche)<li>Marché {{ $e->marche->reference }} — {{ $e->marche->objet }}</li>@endif
        </ol>
    </x-carte>
    <x-carte titre="2. Chaîne de la dépense" :corps="false">
        <table class="table table-sm" data-testid="chaine"><thead><tr><th>Étape</th><th>Référence</th><th>Date</th><th class="montant">Montant</th><th>Statut</th><th>Saisi par</th><th>Pièces</th></tr></thead><tbody>
        @foreach ($objets as $o)
            <tr><td>{{ ['Engagement' => 'Engagement', 'Degagement' => 'Dégagement', 'Mandatement' => 'Mandatement', 'Decaissement' => 'Décaissement'][class_basename($o)] }}</td>
                <td><a href="{{ $o->urlDossier() }}">{{ $o->reference }}</a></td>
                <td>{{ ($o->date_engagement ?? $o->date_mandat ?? $o->date_paiement ?? $o->created_at)->format('d/m/Y') }}</td>
                <td class="montant">@nombre($o->montant)</td><td><x-statut :statut="$o->statut" /></td>
                <td class="small">{{ $o->saisisseur?->name }}</td>
                <td class="small">@foreach ($o->pieces()->get() as $p)<a href="{{ route('pieces.show', $p) }}">{{ $p->nom_original }}</a><br>@endforeach</td></tr>
        @endforeach
        </tbody></table>
    </x-carte>
    <x-carte titre="3. Journal chronologique" :corps="false">@include('audit.table', ['entrees' => $evenements])</x-carte>
</x-layouts.app>
