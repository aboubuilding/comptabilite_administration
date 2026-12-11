<x-layouts.app :titre="$hors ? 'Dépenses hors PTBA' : 'Dépenses'">
    <x-slot:actions>
        @if ($aValider > 0)@can('depenses.valider')<a class="btn btn-warning btn-sm" href="{{ route('depenses.index', ['a_valider' => 1, 'exercice_id' => 'tous']) }}" data-testid="a-valider"><i aria-hidden="true" class="bi bi-hourglass-split"></i> À valider ({{ $aValider }})</a>@endcan @endif
        @can('engagements.saisir')<a class="btn btn-primary btn-sm" href="{{ route('depenses.create', $hors ? ['rattachement' => 'hors_ptba'] : []) }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> {{ $hors ? 'Nouvelle dépense hors PTBA' : 'Nouvelle dépense' }}</a>@endcan
    </x-slot:actions>
    <x-filtres :reset="route('depenses.index', $hors ? ['rattachement' => 'hors_ptba'] : [])">
        <x-champ nom="exercice_id" libelle="Exercice" :options="['tous' => 'Tous'] + $exercices->all()" :valeur="request('exercice_id', $exerciceId)" :vide="false" col="col-md-2" />
        <x-champ nom="rattachement" libelle="Rattachement PTBA" :options="['ptba' => 'Rattaché à un PTBA', 'hors_ptba' => 'Hors PTBA']" :valeur="request('rattachement')" vide="Tous" col="col-md-2" />
        <x-champ nom="pip" libelle="Inscription au PIP" :options="['oui' => 'Inscrit au PIP', 'non' => 'Hors PIP']" :valeur="request('pip')" vide="Tous" col="col-md-2" />
        <x-champ nom="a_valider" libelle="Saisies" :options="['1' => 'Avec saisie en attente']" :valeur="request('a_valider')" vide="Toutes" col="col-md-2" />
        <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="request('direction_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="ptba_id" libelle="PTBA" :options="$ptbas" :valeur="request('ptba_id')" vide="Tous" col="col-md-2" />
        <x-champ nom="source_id" libelle="Source" :options="$sources" :valeur="request('source_id')" vide="Toutes" col="col-md-2" />
        <x-champ nom="q" libelle="Recherche" :valeur="request('q')" col="col-md-3" />
    </x-filtres>
    <x-carte :corps="false">
        <table class="table table-hover align-middle" data-testid="liste-depenses">
            <thead><tr><th>Référence</th><th>{{ $hors ? 'Catégorie' : 'Imputation' }}</th><th>Objet / bénéficiaire</th><th>Source</th><th class="montant">Engagé</th><th class="montant">Ordonnancé</th><th class="montant">Décaissé</th><th></th></tr></thead>
            <tbody>
            @forelse ($operations as $o)
                @php $m = $montants[$o->id]; @endphp
                <tr><td><a href="{{ route('depenses.show', $o) }}" class="fw-bold">{{ $o->reference }}</a></td>
                    <td class="small">{{ $o->ptba?->code ?? $o->categorie?->libelle }}<div class="text-muted">{{ $o->ligne->code }}</div></td>
                    <td>{{ $o->objet }}<div class="small text-muted">{{ $o->beneficiaire }}</div></td><td>{{ $o->codesSources() }}</td>
                    <td class="montant">@nombre($m['engage'])</td><td class="montant">@nombre($m['mandate'])</td><td class="montant">@nombre($m['paye'])</td>
                    <td>@if ($attentes[$o->id] ?? false)<span class="badge text-bg-warning">{{ $attentes[$o->id] }} en attente</span>@endif</td></tr>
            @empty
                <tr><td colspan="8" class="text-muted">Aucune dépense pour ces critères.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
    {{ $operations->links() }}
</x-layouts.app>
