{{-- Champs d'une saisie de phase ; ceux du décaissement et les pièces exigées dépendent de la phase.
     $ventile : la devise et les montants par source sont saisis à part (assistant).
     $parts : plusieurs sources (collection de ['source', 'montant']) : un montant par source au lieu d'un seul. --}}
@php
    $ev ??= null;
    $ventile ??= false;
    $parts ??= null;
    $requises = $phase->pieces_requises ?? [];
    $reference = $devises->firstWhere('reference', true);
    // Une saisie en attente garde sa devise même si celle-ci a été désactivée depuis.
    $choix = $ev && ! $devises->contains('id', $ev->devise_id) ? $devises->concat([$ev->devise]) : $devises;
    $parites = $choix->mapWithKeys(fn ($d) => [$d->id => $d->parite === null || $d->reference ? '' : \App\Support\Argent::formatCours($d->parite)]);
@endphp
@unless ($ventile)
<x-champ nom="devise_id" libelle="Devise" :options="$choix->mapWithKeys(fn ($d) => [$d->id => $d->code.' — '.$d->libelle])" :valeur="$ev?->devise_id ?? $reference?->id" :vide="false" requis
         data-devise :data-parites="$parites->toJson()" :data-reference="$reference?->id" />
@if ($parts)
    @foreach ($parts as $part)
        <x-champ :nom="'montants['.$part['source']->id.']'" :libelle="'Montant — source '.$part['source']->code" type="montant" :valeur="$part['montant'] ?? null" :aide="$part['aide'] ?? 'Dans la devise choisie.'" />
    @endforeach
@else
<x-champ nom="montant" libelle="Montant" type="montant" :valeur="$ev?->montant_devise" requis data-montant aide="Dans la devise choisie." />
@endif
<x-champ nom="taux" libelle="Taux de change (FCFA pour 1 unité)" :valeur="$ev && $ev->taux && ! $ev->devise?->reference ? \App\Support\Argent::formatCours($ev->taux) : null" data-taux
         aide="Prérempli par la parité de la devise, modifiable." />
@unless ($parts)<div class="col-md-6" data-contre-valeur><span class="form-label small fw-bold mb-1 d-block">Contre-valeur indicative</span><output class="form-control-plaintext">—</output><div class="form-text">Calculée par le serveur à l'enregistrement (arrondie au centime).</div></div>@endunless
@endunless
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
