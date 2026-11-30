<x-layouts.app :titre="'Mandat '.$m->reference" :fil="['Mandatements' => route('mandatements.index')]">
    <div class="carte"><div class="carte-corps d-flex justify-content-between flex-wrap gap-2"><x-statut :statut="$m->statut" data-testid="statut" />
        <x-actions-operation :op="$m" type="mandatement" saisie="mandatements.saisir" annulation="mandatements.annuler" :edition="route('mandatements.edit', $m)" /></div></div>
    <div class="row g-2 mb-3">
        <x-kpi libelle="Montant" :valeur="\App\Support\Argent::format($situation['montant'])" />
        <x-kpi libelle="Payé" :valeur="\App\Support\Argent::format($situation['paye'])" />
        <x-kpi libelle="Reste à payer" :valeur="\App\Support\Argent::format($situation['reste_a_payer'])" />
    </div>
    <div class="row">
        <div class="col-lg-7"><x-carte titre="Informations"><dl class="fiche">
            <dt>Engagement</dt><dd><a href="{{ route('engagements.show', $m->engagement) }}">{{ $m->engagement->reference }}</a> — {{ $m->engagement->objet }}</dd>
            <dt>Imputation</dt><dd>{{ $m->engagement->ptba?->code ?? 'Hors PTBA' }} · {{ $m->engagement->ligne->code }}</dd>
            <dt>Source (héritée)</dt><dd>{{ $m->engagement->source->code }}</dd><dt>Date</dt><dd>@date($m->date_mandat)</dd><dt>Bénéficiaire</dt><dd>{{ $m->beneficiaire }}</dd>
            @if ($m->facture)<dt>Facture</dt><dd>{{ $m->facture->numero }} — @montant($m->facture->montant)</dd>@endif
            <dt>Service fait le</dt><dd>@date($m->service_fait_le), attesté par {{ $m->attestant->name }}</dd><dt>Constat</dt><dd>{{ $m->service_fait_description }}</dd>
            <dt>Observations</dt><dd>{{ $m->observations ?: '—' }}</dd><dt>Saisi par</dt><dd>{{ $m->saisisseur->name }}</dd>
        </dl></x-carte></div>
        <div class="col-lg-5"><x-pieces :objet="$m" titre="Pièces" :categories="['service_fait' => 'Justificatif du service fait', 'justificatif' => 'Autre pièce']" /></div>
    </div>
    <x-carte titre="Paiements" :corps="false">
        @if (\App\Support\Argent::positif($situation['reste_a_payer']))<x-slot:actions>@can('decaissements.saisir', $m)<a class="btn btn-sm btn-primary" href="{{ route('decaissements.create', ['mandatement_id' => $m->id]) }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Payer</a>@endcan</x-slot:actions>
@endif
        <table class="table table-sm"><tbody>
            @forelse ($m->decaissements as $p)<tr><td><a href="{{ route('decaissements.show', $p) }}">{{ $p->reference }}</a></td><td>@date($p->date_paiement)</td><td class="montant">@montant($p->montant)</td><td><x-statut :statut="$p->statut" /></td></tr>@empty<tr><td class="text-muted">Aucun paiement.</td></tr>@endforelse
        </tbody></table>
    </x-carte>
</x-layouts.app>
