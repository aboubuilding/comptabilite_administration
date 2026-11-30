<x-layouts.app :titre="$paiement ? 'Modifier '.$paiement->reference : 'Nouveau paiement'" :fil="['Décaissements' => route('decaissements.index'), $mandat->reference => route('mandatements.show', $mandat)]">
    <div class="alert alert-light border d-flex gap-2 align-items-center flex-wrap">
        <span class="me-auto">Mandat <strong>{{ $mandat->reference }}</strong> — {{ $mandat->beneficiaire }} · reste à payer : <strong data-testid="reste-a-payer">@montant($situation['reste_a_payer'])</strong></span>
        <button type="button" class="btn btn-sm btn-outline-primary" data-cible="#c-montant" data-remplir="{{ $situation['reste_a_payer'] }}"><i aria-hidden="true" class="bi bi-arrow-down-circle"></i> Solde</button>
    </div>
    <form method="POST" action="{{ $paiement ? route('decaissements.update', $paiement) : route('decaissements.store') }}" class="row g-3">
        @csrf @if ($paiement) @method('PUT') @endif
        <input type="hidden" name="jeton" value="{{ $jeton }}"><input type="hidden" name="mandatement_id" value="{{ $mandat->id }}">
        <x-groupe titre="Paiement" icone="cash-coin">
            <x-champ nom="montant" libelle="Montant (FCFA)" type="montant" :valeur="$paiement?->montant" requis />
            <x-champ nom="date_paiement" libelle="Date de paiement" type="date" :valeur="$paiement?->date_paiement ?? today()" requis />
            <x-champ nom="beneficiaire" libelle="Bénéficiaire" :valeur="$paiement?->beneficiaire ?? $mandat->beneficiaire" requis />
        </x-groupe>
        <x-groupe titre="Règlement" icone="bank">
            <x-champ nom="mode_paiement" libelle="Mode de paiement" :options="\App\Models\Decaissement::MODES" :valeur="$paiement?->mode_paiement ?? 'virement'" requis />
            <x-champ nom="compte_tresorerie_id" libelle="Compte bancaire ou caisse" :options="$comptes" :valeur="$paiement?->compte_tresorerie_id" requis />
            <x-champ nom="reference_transaction" libelle="Référence de transaction" :valeur="$paiement?->reference_transaction" aide="Obligatoire hors espèces ; unique par compte." />
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ route('mandatements.show', $mandat) }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
