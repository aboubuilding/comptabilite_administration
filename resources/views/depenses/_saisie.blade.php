{{-- Champs d'une saisie de phase ; ceux du décaissement et les pièces exigées dépendent de la phase. --}}
@php
    $ev ??= null;
    $requises = $phase->pieces_requises ?? [];
@endphp
<x-champ nom="montant" libelle="Montant (FCFA)" type="montant" :valeur="$ev?->montant" requis />
<x-champ nom="date_evenement" libelle="Date" type="date" :valeur="$ev?->date_evenement ?? today()" requis />
@if ($phase->type === 'decaissement')
    <x-champ nom="compte_tresorerie_id" libelle="Compte ou caisse" :options="$comptes" :valeur="$ev?->compte_tresorerie_id" requis />
    <x-champ nom="mode_paiement" libelle="Mode de paiement" :options="\App\Models\Evenement::MODES_PAIEMENT" :valeur="$ev?->mode_paiement" requis />
    <x-champ nom="reference_transaction" libelle="Référence de la transaction" :valeur="$ev?->reference_transaction" aide="Obligatoire sauf en espèces." />
@endif
@if ($phase->type === 'ordonnancement')
    <x-champ nom="service_fait_le" libelle="Service fait le" type="date" :valeur="$ev?->service_fait_le" />
@endif
@if ($factures->isNotEmpty())
    <x-champ nom="facture_id" libelle="Facture du marché" :options="$factures" :valeur="$ev?->facture_id" vide="— Aucune —" />
@endif
<x-champ nom="observations" libelle="Observations" type="textarea" :valeur="$ev?->observations" col="col-12" />
@foreach ($requises as $categorie)
    <x-champ :nom="'pieces['.$categorie.']'" :libelle="(\App\Support\Pieces::CATEGORIES[$categorie] ?? $categorie).' (pièce exigée)'" type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" :requis="! $ev" />
@endforeach
@unless (in_array('justificatif', $requises, true))
    <x-champ nom="pieces[justificatif]" libelle="Pièce justificative (facultative)" type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" />
@endunless
