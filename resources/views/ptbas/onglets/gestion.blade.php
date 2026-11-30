@php
    $u = auth()->user();
    $lecture = \App\Support\Tenancy\Tenant::lectureSeule();
    $action = route('ptbas.action', $ptba);
    $statut = $ptba->statut->value;
    $peutSaisir = ! $lecture && $u->peut('ptba.saisir', $ptba->direction_id);
    $peutCloturer = ! $lecture && $u->peut('ptba.cloturer', $ptba->direction_id);
    $peutDupliquer = $peutSaisir && $exercicesDuplication->isNotEmpty();
@endphp
<x-carte titre="Actions sur le PTBA">
    <div class="d-flex flex-wrap gap-2 align-items-center" data-testid="actions-ptba">
        @if ($peutSaisir && $statut === 'en_execution' && ! $initial)
            <form method="POST" action="{{ $action }}" data-confirm="Figer le budget initial ? Cette photo de référence ne pourra plus être refaite.">@csrf<input type="hidden" name="action" value="figer"><button class="btn btn-primary"><i aria-hidden="true" class="bi bi-camera"></i> Figer le budget initial</button></form>
        @endif
        @if ($peutCloturer && $statut === 'en_execution')<x-bouton-modale cible="cloturer-ptba" icone="lock" classe="btn btn-outline-dark">Clôturer</x-bouton-modale>@endif
        @if ($peutCloturer && $statut === 'cloture')
            <x-bouton-modale cible="rouvrir-ptba" icone="unlock" classe="btn btn-outline-warning">Rouvrir</x-bouton-modale>
            <form method="POST" action="{{ $action }}" data-confirm="Archiver ce PTBA ?">@csrf<input type="hidden" name="action" value="archiver"><button class="btn btn-outline-dark"><i aria-hidden="true" class="bi bi-archive"></i> Archiver</button></form>
        @endif
        @if ($peutDupliquer)<x-bouton-modale cible="dupliquer-ptba" icone="copy" classe="btn btn-outline-primary">Dupliquer vers un autre exercice</x-bouton-modale>@endif
        @can('reporting.exporter')<a class="btn btn-outline-primary" href="{{ route('ptbas.excel', $ptba) }}"><i aria-hidden="true" class="bi bi-file-earmark-excel"></i> Exporter en Excel</a>@endcan
        @if ($initial)@can('reporting.consulter')<a class="btn btn-outline-secondary" href="{{ route('etats.show', ['etat' => 'budget-initial', 'ptba_id' => $ptba->id]) }}"><i aria-hidden="true" class="bi bi-arrow-left-right"></i> Comparer au budget initial</a>@endcan @endif
    </div>
</x-carte>

@if ($peutCloturer && $statut === 'en_execution')
    <x-modale modale-id="cloturer-ptba" titre="Clôturer le PTBA" icone="lock" :action="$action" :caches="['action' => 'cloturer']" bouton="Clôturer" couleur="dark" confirmer="Clôturer ce PTBA ? Plus aucune saisie ne sera possible.">
        <x-champ nom="motif" libelle="Motif de clôture" col="col-12" />
    </x-modale>
@endif
@if ($peutCloturer && $statut === 'cloture')
    <x-modale modale-id="rouvrir-ptba" titre="Rouvrir le PTBA" icone="unlock" :action="$action" :caches="['action' => 'rouvrir']" bouton="Rouvrir" couleur="warning">
        <x-champ nom="motif" libelle="Motif de la réouverture" requis col="col-12" />
    </x-modale>
@endif
@if ($peutDupliquer)
    <x-modale modale-id="dupliquer-ptba" titre="Dupliquer vers un autre exercice" icone="copy" :action="$action" :caches="['action' => 'dupliquer']" bouton="Dupliquer">
        <x-champ nom="exercice_id" libelle="Exercice cible" :options="$exercicesDuplication" requis />
        <x-champ nom="code" libelle="Code du nouveau PTBA" requis />
    </x-modale>
@endif

<x-carte titre="Budget initial et budget actualisé" :corps="false">
    <table class="table table-sm"><thead><tr><th>Budget</th><th class="montant">Budget total</th><th>Date</th></tr></thead><tbody>
    @foreach ($ptba->versions->whereIn('statut', ['en_vigueur', 'figee']) as $v)
        <tr><td><a href="{{ route('ptbas.show', [$ptba, 'version' => $v->id]) }}">{{ \App\Models\PtbaVersion::STATUTS[$v->statut] }}</a></td><td class="montant">@nombre($v->budget_total)</td><td>{{ $v->statut === 'figee' ? 'figé le '.$v->valide_le?->format('d/m/Y H:i') : 'mis à jour en continu' }}</td></tr>
    @endforeach
    </tbody></table>
</x-carte>
<x-pieces :objet="$version" titre="Pièces du PTBA" />
