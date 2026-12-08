<x-layouts.app :titre="$ptba->code.' — '.$ptba->intitule" :fil="['PTBA' => route('ptbas.index'), $ptba->code => null]">
    <x-slot:actions>
        @if ($ptba->statut->value === 'en_execution') @can('ptba.saisir', $ptba)<a class="btn btn-sm btn-outline-secondary" href="{{ route('ptbas.edit', $ptba) }}"><i aria-hidden="true" class="bi bi-pencil"></i> Informations</a>@endcan @endif
        @can('reporting.exporter')
            <a class="btn btn-sm btn-outline-primary" href="{{ route('ptbas.excel', $ptba) }}"><i aria-hidden="true" class="bi bi-file-earmark-excel"></i> Excel</a>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('etats.show', ['etat' => 'ptba-complet', 'ptba_id' => $ptba->id]) }}"><i aria-hidden="true" class="bi bi-printer"></i> État complet</a>
            <a class="btn btn-sm btn-outline-primary" href="{{ route('etats.show', ['etat' => 'ptba-complet', 'ptba_id' => $ptba->id, 'format' => 'pdf']) }}"><i aria-hidden="true" class="bi bi-file-earmark-pdf"></i> PDF</a>
        @endcan
    </x-slot:actions>

    <div class="carte"><div class="carte-corps d-flex flex-wrap gap-3 align-items-center">
        <x-statut :statut="$ptba->statut" data-testid="statut-ptba" />
        <span><i aria-hidden="true" class="bi bi-diagram-2"></i> {{ $ptba->direction->libelle }}</span><span>Exercice {{ $ptba->exercice->annee }}</span><span><i aria-hidden="true" class="bi bi-kanban"></i> @if ($ptba->projet)Projet <a href="{{ route('projets.show', $ptba->projet) }}">{{ $ptba->projet->code }}</a>@else PTBA hors projet @endif</span>
        <span>@date($ptba->date_debut) → @date($ptba->date_fin)</span><span>Responsable : {{ $ptba->responsable->name }}</span>
        @if ($initial)
            <form method="GET" class="ms-auto d-flex gap-1 align-items-center">
                <input type="hidden" name="onglet" value="{{ $onglet }}">
                <label for="version" class="small">Budget affiché</label>
                <select name="version" id="version" class="form-select form-select-sm w-auto" data-auto-submit>
                    @foreach ($ptba->versions->whereIn('statut', ['en_vigueur', 'figee'])->sortByDesc('numero') as $v)<option value="{{ $v->id }}" @selected($v->id === $version->id)>{{ \App\Models\PtbaVersion::STATUTS[$v->statut] }}</option>@endforeach
                </select>
            </form>
        @endif
    </div></div>

    <ul class="nav nav-tabs mb-3">
        @foreach (['plan' => ['Composantes et activités', 'diagram-3'], 'synthese' => ['Synthèse', 'speedometer2'], 'budget' => ['Financements par source', 'cash-stack'], 'suivi' => ['Programmation et suivi', 'bar-chart-steps'], 'gestion' => ['Clôture et pièces', 'sliders']] as $cle => [$libelle, $icone])
            <li class="nav-item"><a class="nav-link {{ $onglet === $cle ? 'active' : '' }}" href="{{ route('ptbas.show', [$ptba, 'onglet' => $cle, 'version' => $version->id]) }}"><i aria-hidden="true" class="bi bi-{{ $icone }}"></i> {{ $libelle }}</a></li>
        @endforeach
    </ul>

    @if ($anomalies && in_array($onglet, ['synthese', 'budget']))
        <div class="alert alert-warning" data-testid="anomalies"><strong>{{ count($anomalies) }} point(s) à vérifier :</strong><ul class="mb-0">@foreach ($anomalies as $a)<li>{{ $a }}</li>@endforeach</ul></div>
    @elseif ($anomalies && $onglet === 'plan')
        <div class="alert alert-warning py-2 small">{{ count($anomalies) }} point(s) à vérifier sur ce PTBA : <a href="{{ route('ptbas.show', [$ptba, 'onglet' => 'synthese']) }}">voir la liste</a>.</div>
    @elseif ($version->modifiable() && $onglet === 'synthese')
        <div class="alert alert-success small"><i aria-hidden="true" class="bi bi-check-circle"></i> Les contrôles de cohérence sont satisfaits.</div>
    @endif

    @include('ptbas.onglets.'.$onglet)
</x-layouts.app>
