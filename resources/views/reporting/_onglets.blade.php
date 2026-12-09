@php $actif = request()->route()->getName(); $params = \App\Services\Reporting\SituationService::url($filtres, ['mesure' => null]); @endphp
<ul class="nav nav-tabs mb-3 no-print" data-testid="onglets-suivi">
    @foreach (['situation' => 'Situation par regroupement', 'situation.croise' => 'Activités et sources', 'situation.consolidation' => 'Consolidation'] as $route => $libelle)
        <li class="nav-item"><a class="nav-link {{ $actif === $route ? 'active' : '' }}" href="{{ route($route, $params) }}">{{ $libelle }}</a></li>
    @endforeach
</ul>
