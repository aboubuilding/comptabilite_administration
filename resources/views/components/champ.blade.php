{{-- Deux champs par ligne. Dans une fenêtre modale, identifiants et saisie restaurée sont propres à la modale. --}}
@props(['nom', 'libelle', 'type' => 'text', 'valeur' => null, 'requis' => false, 'options' => null, 'vide' => '— Choisir —', 'col' => 'col-md-6', 'aide' => null, 'id' => null])
@aware(['modaleId' => null])
@php
    $cle = str_replace(['[', ']'], ['.', ''], $nom);
    $id = $id ?: ($modaleId ? $modaleId.'-' : 'c-').str_replace('.', '-', $cle);
    $brut = $valeur instanceof \DateTimeInterface ? $valeur->format('Y-m-d') : ($valeur instanceof \BackedEnum ? $valeur->value : $valeur);
    // Après une erreur, seule la saisie du formulaire envoyé est restaurée.
    $concerne = old('_modale') === $modaleId;
    $v = $concerne ? old($cle, $brut) : $brut;
    $erreur = $concerne && $errors->has($cle) ? 'is-invalid' : '';
@endphp
<div class="{{ $col }}">
    @if ($type === 'checkbox')
        <div class="form-check mt-md-4">
            <input type="hidden" name="{{ $nom }}" value="0">
            <input class="form-check-input" type="checkbox" name="{{ $nom }}" id="{{ $id }}" value="1" @checked($v) {{ $attributes }}>
            <label class="form-check-label" for="{{ $id }}">{{ $libelle }}</label>
        </div>
    @else
        <label class="form-label small fw-bold mb-1" for="{{ $id }}">{{ $libelle }}@if ($requis) <span class="text-danger">*</span>@endif</label>
        @if ($options !== null)
            <select class="form-select {{ $erreur }}" name="{{ $nom }}" id="{{ $id }}" @required($requis) {{ $attributes }}>
                @if ($vide !== false)<option value="">{{ $vide }}</option>@endif
                @foreach ($options as $k => $l)<option value="{{ $k }}" @selected((string) $v === (string) $k)>{{ $l }}</option>@endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea class="form-control {{ $erreur }}" name="{{ $nom }}" id="{{ $id }}" @required($requis) {{ $attributes->merge(['rows' => 2]) }}>{{ $v }}</textarea>
        @else
            <input class="form-control {{ $erreur }}" type="{{ $type === 'montant' ? 'text' : $type }}" @if ($type === 'montant') inputmode="decimal" @endif
                   name="{{ $nom }}" id="{{ $id }}" @if ($type !== 'file') value="{{ $type === 'password' ? '' : $v }}" @endif @required($requis) {{ $attributes }}>
        @endif
    @endif
    @if ($aide)<div class="form-text">{{ $aide }}</div>@endif
</div>
