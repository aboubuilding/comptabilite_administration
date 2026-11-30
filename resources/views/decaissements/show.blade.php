<x-layouts.app :titre="'Paiement '.$p->reference" :fil="['Décaissements' => route('decaissements.index')]">
    <div class="carte"><div class="carte-corps d-flex justify-content-between flex-wrap gap-2"><x-statut :statut="$p->statut" data-testid="statut" />
        <x-actions-operation :op="$p" type="decaissement" saisie="decaissements.saisir" annulation="decaissements.annuler" :edition="route('decaissements.edit', $p)" /></div></div>
    <div class="row">
        <div class="col-lg-7"><x-carte titre="Informations"><dl class="fiche">
            <dt>Montant</dt><dd class="fw-bold">@montant($p->montant)</dd><dt>Date</dt><dd>@date($p->date_paiement)</dd>
            <dt>Mandat</dt><dd><a href="{{ route('mandatements.show', $p->mandatement) }}">{{ $p->mandatement->reference }}</a></dd>
            <dt>Engagement</dt><dd><a href="{{ route('engagements.show', $p->mandatement->engagement) }}">{{ $p->mandatement->engagement->reference }}</a></dd>
            <dt>Source (héritée)</dt><dd>{{ $p->mandatement->engagement->source->code }}</dd><dt>Bénéficiaire</dt><dd>{{ $p->beneficiaire }}</dd>
            <dt>Mode</dt><dd>{{ \App\Models\Decaissement::MODES[$p->mode_paiement] }}</dd><dt>Compte ou caisse</dt><dd>{{ $p->compte->code }} — {{ $p->compte->libelle }}</dd>
            <dt>Transaction</dt><dd>{{ $p->reference_transaction ?: '—' }}</dd><dt>Saisi par</dt><dd>{{ $p->saisisseur->name }}</dd>
        </dl></x-carte></div>
        <div class="col-lg-5"><x-pieces :objet="$p" titre="Pièces" :categories="['paiement' => 'Pièce de paiement', 'justificatif' => 'Autre pièce']" /></div>
    </div>
</x-layouts.app>
