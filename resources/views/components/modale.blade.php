{{-- Fenêtre modale portant un formulaire court. Elle se rouvre d'elle-même après une erreur de saisie. --}}
@props(['modaleId', 'titre', 'action', 'icone' => 'pencil-square', 'methode' => 'POST', 'bouton' => 'Enregistrer', 'iconeBouton' => 'check-lg',
    'couleur' => 'primary', 'fichiers' => false, 'caches' => [], 'confirmer' => null, 'taille' => 'modal-lg', 'ajax' => false, 'ouvrir' => false])
@php $id = $modaleId;
    $rouvrir = old('_modale') === $id || $ouvrir; @endphp
@push('modales')
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-titre" aria-hidden="true" @if ($rouvrir) data-rouvrir @endif>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable {{ $taille }}">
        <form class="modal-content" method="POST" action="{{ $action }}" @if ($fichiers) enctype="multipart/form-data" @endif @if ($confirmer) data-confirm="{{ $confirmer }}" @endif @if ($ajax) data-ajax @endif>
            @csrf
            @if ($methode !== 'POST') @method($methode) @endif
            <input type="hidden" name="_modale" value="{{ $id }}">
            @foreach ($caches as $n => $v)<input type="hidden" name="{{ $n }}" value="{{ $v }}">@endforeach
            <div class="modal-header">
                <h2 class="modal-title h5" id="{{ $id }}-titre"><i aria-hidden="true" class="bi bi-{{ $icone }}"></i> {{ $titre }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer la fenêtre"></button>
            </div>
            <div class="modal-body">
                @if ($rouvrir && session('erreur'))<div class="alert alert-danger small" role="alert">{{ session('erreur') }}</div>@endif
                @if ($rouvrir && $errors->any())<div class="alert alert-danger small" role="alert">{{ $errors->first() }}</div>@endif
                <div class="row g-3">{{ $slot }}</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i aria-hidden="true" class="bi bi-x-circle"></i> Fermer</button>
                <button type="submit" class="btn btn-{{ $couleur }}"><i aria-hidden="true" class="bi bi-{{ $iconeBouton }}"></i> {{ $bouton }}</button>
            </div>
        </form>
    </div>
</div>
@endpush
