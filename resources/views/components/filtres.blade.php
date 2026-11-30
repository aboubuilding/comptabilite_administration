@props(['reset' => url()->current()])
<form method="GET" class="carte"><div class="carte-corps row g-2 align-items-end">
    {{ $slot }}
    <div class="col-auto"><button class="btn btn-sm btn-primary"><i aria-hidden="true" class="bi bi-funnel"></i> Filtrer</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ $reset }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Réinitialiser</a></div>
</div></form>
