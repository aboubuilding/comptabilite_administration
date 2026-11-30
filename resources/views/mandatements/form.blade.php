<x-layouts.app :titre="$mandat ? 'Modifier '.$mandat->reference : 'Nouveau mandat'" :fil="['Mandatements' => route('mandatements.index'), $engagement->reference => route('engagements.show', $engagement)]">
    <div class="alert alert-light border d-flex gap-2 align-items-center flex-wrap">
        <span class="me-auto">Engagement <strong>{{ $engagement->reference }}</strong> — {{ $engagement->objet }} · source {{ $engagement->source->code }} (héritée) · reste à mandater : <strong data-testid="reste-a-mandater">@montant($situation['reste_a_mandater'])</strong></span>
        <button type="button" class="btn btn-sm btn-outline-primary" data-cible="#c-montant" data-remplir="{{ $situation['reste_a_mandater'] }}"><i aria-hidden="true" class="bi bi-arrow-down-circle"></i> Tout le reste</button>
    </div>
    <form method="POST" action="{{ $mandat ? route('mandatements.update', $mandat) : route('mandatements.store') }}" class="row g-3">
        @csrf @if ($mandat) @method('PUT') @endif
        <input type="hidden" name="jeton" value="{{ $jeton }}"><input type="hidden" name="engagement_id" value="{{ $engagement->id }}">
        <x-groupe titre="Mandat" icone="file-earmark-check">
            <x-champ nom="montant" libelle="Montant (FCFA)" type="montant" :valeur="$mandat?->montant" requis />
            <x-champ nom="date_mandat" libelle="Date du mandat" type="date" :valeur="$mandat?->date_mandat ?? today()" requis />
            <x-champ nom="beneficiaire" libelle="Bénéficiaire" :valeur="$mandat?->beneficiaire ?? $engagement->beneficiaire" requis />
            @if ($factures->isNotEmpty())<x-champ nom="facture_id" libelle="Facture du marché" :options="$factures" :valeur="$mandat?->facture_id" />@endif
        </x-groupe>
        <x-groupe titre="Service fait" icone="patch-check">
            <x-champ nom="service_fait_le" libelle="Date du service fait" type="date" :valeur="$mandat?->service_fait_le" requis />
            <x-champ nom="service_fait_description" libelle="Constat du service fait" type="textarea" :valeur="$mandat?->service_fait_description" requis aide="La pièce justificative du service fait se joint ensuite sur la fiche du mandat." />
            <x-champ nom="observations" libelle="Observations" type="textarea" :valeur="$mandat?->observations" />
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ route('engagements.show', $engagement) }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
