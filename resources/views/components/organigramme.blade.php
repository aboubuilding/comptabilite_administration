{{-- Circuit dessiné par OrgChart (resources/js/organigramme.js). Chaque étape : titre, lignes, classe, modale à ouvrir. --}}
@props(['etapes'])
@if (count($etapes))
    <div {{ $attributes->class('organigramme') }} data-organigramme="{{ json_encode(array_values($etapes), JSON_UNESCAPED_UNICODE) }}"></div>
@endif
