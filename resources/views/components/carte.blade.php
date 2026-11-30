@props(['titre' => null, 'corps' => true])
<section {{ $attributes->class('carte') }}>
    @if ($titre || isset($actions))
        <div class="carte-titre"><h2>{{ $titre }}</h2><div class="d-flex gap-2 flex-wrap no-print">{{ $actions ?? '' }}</div></div>
    @endif
    <div class="{{ $corps ? 'carte-corps' : 'table-responsive' }}">{{ $slot }}</div>
</section>
