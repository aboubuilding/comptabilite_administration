{{-- Corriger ou annuler une saisie ; le service revérifie les droits, les plafonds et l'ordre des annulations. --}}
@props(['op', 'type', 'saisie', 'annulation' => null, 'edition' => null])
@php
    $u = auth()->user();
    $direction = $op->directionDossier();
    $vivante = $op->statut->value !== 'annule';
@endphp
@if (! \App\Support\Tenancy\Tenant::lectureSeule())
    <div class="d-flex flex-wrap gap-2 align-items-center" data-testid="actions-{{ $type }}">
        @if ($vivante && $edition && $u->peut($saisie, $direction))
            <a class="btn btn-sm btn-outline-secondary" href="{{ $edition }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</a>
        @endif
        @if ($vivante && $annulation && $u->peut($annulation, $direction))
            <x-bouton-modale :cible="'annuler-'.$type.'-'.$op->id" icone="slash-circle" classe="btn btn-sm btn-outline-danger" :aria-label="'Annuler la saisie '.$op->reference">Annuler la saisie</x-bouton-modale>
            <x-modale :modale-id="'annuler-'.$type.'-'.$op->id" :titre="'Annuler '.$op->reference" icone="slash-circle" :action="route('operations.agir', [$type, $op->id, 'annuler'])" bouton="Confirmer l'annulation" couleur="danger">
                <p class="small text-muted mb-0">La saisie reste visible avec son motif et ne compte plus dans les montants.</p>
                <x-champ nom="motif" libelle="Motif d'annulation" requis minlength="5" col="col-12" />
            </x-modale>
        @endif
    </div>
@endif
@if (! $vivante)<div class="alert alert-secondary small mt-2 mb-0">Annulé le {{ $op->annule_le?->format('d/m/Y H:i') }} : {{ $op->motif_annulation }}</div>@endif
