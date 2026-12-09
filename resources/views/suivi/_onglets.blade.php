<ul class="nav nav-tabs mb-3 no-print" data-testid="onglets-physique">
    @foreach (['suivi' => 'Réalisations', 'suivi.ecarts' => 'Écarts physique et financier'] as $route => $libelle)
        <li class="nav-item"><a class="nav-link {{ request()->route()->getName() === $route ? 'active' : '' }}" href="{{ route($route, array_filter(['ptba_id' => $ptba?->id])) }}">{{ $libelle }}</a></li>
    @endforeach
</ul>
