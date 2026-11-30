{{-- Groupe de champs avec son en-tête ; les champs s'y disposent deux par ligne. --}}
@props(['titre', 'icone' => 'input-cursor-text', 'aide' => null])
<div class="col-12">
    <fieldset {{ $attributes->class('groupe-champs') }}>
        <legend class="groupe-titre"><i aria-hidden="true" class="bi bi-{{ $icone }}"></i> {{ $titre }}</legend>
        @if ($aide)<p class="small text-muted px-3 pt-2 mb-0">{{ $aide }}</p>@endif
        <div class="row g-3 p-3">{{ $slot }}</div>
    </fieldset>
</div>
