<x-layouts.app :titre="'Mobilisation '.$m->reference" :fil="['Mobilisations' => route('mobilisations.index')]">
    <div class="carte"><div class="carte-corps d-flex justify-content-between flex-wrap gap-2"><x-statut :statut="$m->statut" data-testid="statut" />
        <x-actions-operation :op="$m" type="mobilisation" saisie="mobilisations.saisir" annulation="mobilisations.annuler" :edition="route('mobilisations.edit', $m)" /></div></div>
    <x-carte titre="Informations"><dl class="fiche">
        <dt>Source</dt><dd>{{ $m->source->code }} — {{ $m->source->libelle }}</dd><dt>Portée</dt><dd>{{ $m->ptba?->code ?? 'Hors PTBA' }} · exercice {{ $m->exercice->annee }}</dd>
        <dt>Date</dt><dd>@date($m->date_mobilisation)</dd><dt>Montant</dt><dd class="fw-bold">@montant($m->montant)</dd><dt>Justificatif</dt><dd>{{ $m->justificatif ?: '—' }}</dd><dt>Saisi par</dt><dd>{{ $m->saisisseur->name }}</dd>
    </dl></x-carte>
    <x-pieces :objet="$m" />
</x-layouts.app>
