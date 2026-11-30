@props(['statut', 'libelles' => []])
@php
    if ($statut instanceof \BackedEnum) {
        [$texte, $couleur] = [$statut->label(), $statut->couleur()];
    } else {
        $texte = $libelles[$statut] ?? $statut;
        $couleur = match ($statut) {
            'active', 'ouvert', 'en_vigueur', 'valide', 'validee', 'execution', 'approuve', 'solde', 'importe' => 'success',
            'en_attente', 'soumise', 'soumis', 'remis', 'en_cours', 'attribue' => 'warning',
            'rejetee', 'rejete', 'refusee', 'suspendue', 'resilie' => 'danger',
            'annule', 'annulee', 'cloture', 'archive', 'remplacee', 'abandonnee' => 'dark',
            default => 'secondary',
        };
    }
@endphp
<span {{ $attributes->class('badge text-bg-'.$couleur) }}>{{ $texte }}</span>
