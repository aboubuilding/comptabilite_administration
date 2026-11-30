@props(['libelle', 'valeur', 'lien' => null, 'detail' => null, 'col' => 'col-6 col-lg-3'])
<div class="{{ $col }}">
    <{{ $lien ? 'a' : 'div' }} class="kpi" @if ($lien) href="{{ $lien }}" @endif data-testid="kpi-{{ \Illuminate\Support\Str::slug($libelle) }}">
        <div class="libelle">{{ $libelle }}</div>
        <div class="valeur">{{ $valeur }}</div>
        @if ($detail)<div class="detail">{{ $detail }}</div>@endif
    </{{ $lien ? 'a' : 'div' }}>
</div>
