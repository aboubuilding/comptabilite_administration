<x-layouts.app :titre="$projet->code.' — '.$projet->intitule" :fil="['Projets PIP' => route('projets.index'), $projet->code => null]">
    <x-slot:actions>
        @can('update', $projet)<a class="btn btn-sm btn-outline-secondary" href="{{ route('projets.edit', $projet) }}" data-testid="modifier-projet"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</a>@endcan
        @can('changerStatut', $projet)
            @if ($projet->enCours())
                <x-bouton-modale cible="statut-projet" icone="lock" classe="btn btn-sm btn-outline-danger" data-testid="cloturer-projet">Clôturer</x-bouton-modale>
            @else
                <x-bouton-modale cible="statut-projet" icone="unlock" classe="btn btn-sm btn-outline-primary" data-testid="rouvrir-projet">Rouvrir</x-bouton-modale>
            @endif
        @endcan
    </x-slot:actions>

    <div class="carte"><div class="carte-corps d-flex flex-wrap gap-3 align-items-center">
        <x-statut :statut="$projet->statut" :libelles="\App\Models\Projet::STATUTS" data-testid="statut-projet" />
        <span><i aria-hidden="true" class="bi bi-calendar-range"></i> @date($projet->date_debut) → @date($projet->date_fin)</span>
        <span>Rubrique PIP : {{ $projet->rubrique ? $projet->rubrique->code.' — '.$projet->rubrique->libelle : '—' }}</span>
        <span><i aria-hidden="true" class="bi bi-diagram-2"></i> {{ $projet->direction?->libelle ?? 'Aucune direction' }}</span>
        @if (! $projet->enCours() && $projet->motif_statut)<span class="small text-muted">Motif de clôture : {{ $projet->motif_statut }}</span>@endif
    </div></div>
    @if ($projet->description)<p class="small">{{ $projet->description }}</p>@endif

    <div class="row g-3 mb-3">
        <x-kpi libelle="Coût total" :valeur="\App\Support\Argent::format($projet->cout_total)" col="col-6 col-lg-4" />
        <x-kpi libelle="Budget programmé" :valeur="\App\Support\Argent::format($programme)" detail="Somme des budgets en vigueur des PTBA" col="col-6 col-lg-4" />
        <x-kpi libelle="Reste à programmer" :valeur="\App\Support\Argent::format($reste)" col="col-6 col-lg-4" />
    </div>

    <x-carte titre="PTBA du projet, par exercice" :corps="false">
        <table class="table align-middle" data-testid="ptbas-projet">
            <thead><tr><th>Exercice</th><th>PTBA</th><th>Direction</th><th>Statut</th><th class="montant">Budget</th><th class="montant">Engagé</th><th class="montant">Décaissé</th></tr></thead>
            <tbody>
            @forelse ($ptbas as $p)
                @php $x = $execution[$p->id] ?? null; @endphp
                <tr><td>{{ $p->exercice->annee }}</td>
                    <td>@can('ptba.consulter')<a href="{{ route('ptbas.show', $p) }}" class="fw-bold">{{ $p->code }}</a>@else{{ $p->code }}@endcan<div class="small">{{ $p->intitule }}</div></td>
                    <td>{{ $p->direction->code }}</td>
                    <td><x-statut :statut="$p->statut" /></td>
                    <td class="montant">@nombre($p->versionEnVigueur?->budget_total)</td>
                    <td class="montant">@if ($x)@nombre($x['engage'])<div class="small text-muted">@taux($x['taux_engagement'])</div>@else — @endif</td>
                    <td class="montant">@if ($x)@nombre($x['paye'])<div class="small text-muted">@taux($x['taux_decaissement'])</div>@else — @endif</td></tr>
            @empty
                <tr><td colspan="7" class="text-muted">Aucun PTBA rattaché. Rattachez un PTBA depuis sa fiche (« Informations ») ou à sa création.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>

    <x-pieces :objet="$projet" />

    @can('changerStatut', $projet)
        <x-modale modale-id="statut-projet" :titre="$projet->enCours() ? 'Clôturer le projet' : 'Rouvrir le projet'" :icone="$projet->enCours() ? 'lock' : 'unlock'"
                  :action="route('projets.statut', $projet)" :bouton="$projet->enCours() ? 'Clôturer' : 'Rouvrir'" :icone-bouton="$projet->enCours() ? 'lock' : 'unlock'"
                  :couleur="$projet->enCours() ? 'danger' : 'primary'" :caches="['statut' => $projet->enCours() ? 'cloture' : 'en_cours']" taille="" ajax>
            <x-champ nom="motif" libelle="Motif" type="textarea" requis col="col-12" />
        </x-modale>
    @endcan
</x-layouts.app>
