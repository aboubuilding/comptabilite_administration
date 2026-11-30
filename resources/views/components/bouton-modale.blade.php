@props(['cible', 'icone', 'classe' => 'btn btn-sm btn-primary'])
<button type="button" {{ $attributes->class($classe) }} data-bs-toggle="modal" data-bs-target="#{{ $cible }}"><i aria-hidden="true" class="bi bi-{{ $icone }}"></i> {{ $slot }}</button>
