@use('App\Support\Argent')
@php
    $totalAnnonce = Argent::somme($annonces->pluck('montant'));
    $totalCouts = Argent::somme($couts->pluck('cout_prevu'));
    $affichees = $sources->filter(fn ($s) => $annonces->contains('source_id', $s->id) || $credits->contains('source_id', $s->id)
        || collect($repartition['parts'])->contains(fn ($p) => isset($p[$s->id])));
@endphp
<x-carte titre="Budget et contributions par source" :corps="false">
    @if ($modifiable)
        <x-slot:actions><x-bouton-modale cible="definir-budget" icone="pencil-square">Définir le budget et les contributions</x-bouton-modale></x-slot:actions>
    @endif
    <table class="table table-sm align-middle" data-testid="financements-ptba">
        <thead><tr><th>Source</th><th class="montant">Contribution annoncée</th><th class="montant">Part</th><th class="montant">Réparti sur les activités</th><th class="montant">Engagé</th><th class="montant">Ordonnancé</th><th class="montant">Décaissé</th><th class="montant">Disponible</th></tr></thead>
        <tbody>
        @forelse ($affichees as $s)
            @php $a = $annonces->firstWhere('source_id', $s->id)?->montant; $reparti = Argent::somme($credits->where('source_id', $s->id)->pluck('montant')); $x = $parSource[$s->id] ?? null; @endphp
            <tr><td><strong>{{ $s->code }}</strong> <span class="small text-muted">{{ $s->libelle }}</span></td>
                <td class="montant">@nombre($a)</td><td class="montant">@taux(Argent::taux($a ?? '0', $version->budget_total))</td><td class="montant">@nombre($reparti)</td>
                <td class="montant">@nombre($x['engage'] ?? '0')</td><td class="montant">@nombre($x['mandate'] ?? '0')</td><td class="montant">@nombre($x['paye'] ?? '0')</td><td class="montant">@nombre($x['disponible'] ?? '0')</td></tr>
        @empty
            <tr><td colspan="8" class="text-muted">Aucune contribution ni activité budgétée.</td></tr>
        @endforelse
        <tr class="total"><td>Total</td><td class="montant">@nombre($totalAnnonce)</td><td class="montant">@taux(Argent::taux($totalAnnonce, $version->budget_total))</td><td class="montant">@nombre($totalCredits)</td>
            <td class="montant">@nombre($totaux['engage'])</td><td class="montant">@nombre($totaux['mandate'])</td><td class="montant">@nombre($totaux['paye'])</td><td class="montant">@nombre($totaux['disponible'])</td></tr>
        </tbody>
    </table>
    <div class="p-3 d-flex gap-3 flex-wrap align-items-center">
        <span>Budget total : <strong data-testid="budget-total">@montant($version->budget_total)</strong></span>
        <span class="text-muted">Somme des activités : @montant($totalCouts)</span>
        @if (Argent::superieur($version->budget_total, $totalAnnonce))<span class="badge text-bg-warning fs-6" data-testid="a-rechercher">À rechercher : @montant(Argent::moins($version->budget_total, $totalAnnonce))</span>@endif
    </div>
</x-carte>
@if ($modifiable)
    <x-modale modale-id="definir-budget" titre="Budget total et contributions annoncées" icone="cash-stack" :action="route('ptbas.budget', $ptba)" methode="PUT" bouton="Enregistrer le budget">
        <x-groupe titre="Budget du PTBA" icone="cash">
            <x-champ nom="budget_total" libelle="Budget total (FCFA)" type="montant" :valeur="Argent::positif($version->budget_total) ? $version->budget_total : $totalCouts" requis :aide="'Somme des activités : '.Argent::format($totalCouts)" />
        </x-groupe>
        <x-groupe titre="Contributions annoncées par source" icone="bank">
            @foreach ($sources->filter(fn ($s) => $s->actif) as $s)
                <x-champ :nom="'contributions['.$s->id.']'" :libelle="'Contribution '.$s->code" type="montant" :valeur="$annonces->firstWhere('source_id', $s->id)?->montant" />
            @endforeach
        </x-groupe>
    </x-modale>
@endif
<x-carte titre="Financement par source, à chaque niveau" :corps="false">
    <p class="small text-muted px-3 pt-2 mb-1">Une activité porte son budget et ses crédits par source. Une composante répartie par source plafonne, source par source,
        ses activités ; sinon elle compte pour leur cumul. Les contributions annoncées plafonnent les composantes. Cliquez sur un code pour le détail et l'exécution.</p>
    <table class="table table-sm align-middle" data-testid="financement-niveaux">
        <thead><tr><th>Niveau</th><th class="montant">Budget</th>@foreach ($affichees as $s)<th class="montant">{{ $s->code }}</th>@endforeach<th class="montant">Total financé</th><th></th></tr></thead>
        <tbody>
        <tr class="table-light"><td><strong>{{ $ptba->code }}</strong> <span class="small text-muted">contributions annoncées</span></td><td class="montant">@nombre($version->budget_total)</td>
            @foreach ($affichees as $s)<td class="montant">@nombre($annonces->firstWhere('source_id', $s->id)?->montant ?? '0')</td>@endforeach
            <td class="montant">@nombre($totalAnnonce)</td><td></td></tr>
        @forelse ($niveaux as ['noeud' => $n, 'profondeur' => $p])
            @php
                $id = $n->ptba_element_id;
                $activite = $n->element->type === 'activite';
                $parts = $repartition['parts'][$id] ?? null;
                $cumul = $repartition['cumul'][$id] ?? [];
                $montants = $parts ?? $cumul;
            @endphp
            <tr data-testid="financement-{{ $n->code }}">
                <td style="padding-left: {{ 0.5 + 1.25 * $p }}rem"><a href="{{ route('ptbas.elements.show', [$ptba, $id, 'version' => $version->id]) }}"><strong>{{ $n->code }}</strong></a> <span class="small">{{ $n->libelle }}</span>
                    @if (! $activite)<span class="badge {{ $parts ? 'text-bg-primary' : 'text-bg-light border' }}">{{ $parts ? 'répartie par source' : 'cumul des activités' }}</span>@endif</td>
                <td class="montant">@nombre($activite ? ($repartition['couts'][$id] ?? '0') : $n->budget)</td>
                @foreach ($affichees as $s)
                    <td class="montant">@nombre($montants[$s->id] ?? '0')
                        @if ($parts && ! Argent::egal($cumul[$s->id] ?? '0', $parts[$s->id] ?? '0'))<div class="small text-muted">activités @nombre($cumul[$s->id] ?? '0')</div>@endif</td>
                @endforeach
                <td class="montant">@nombre(Argent::somme($montants))</td>
                <td class="text-end text-nowrap">
                    @if ($modifiable && $activite)<a class="btn btn-sm btn-outline-secondary" href="{{ route('ptbas.elements.show', [$ptba, $id, 'modale' => 'budget']) }}"><i aria-hidden="true" class="bi bi-calculator"></i> Budget</a>@endif
                    @if ($modifiable && ! $activite)<a class="btn btn-sm btn-outline-secondary" href="{{ route('ptbas.elements.show', [$ptba, $id, 'modale' => 'repartition']) }}"><i aria-hidden="true" class="bi bi-bank"></i> Répartir</a>@endif
                </td></tr>
        @empty
            <tr><td colspan="{{ $affichees->count() + 4 }}" class="text-muted">Aucune composante ni activité.</td></tr>
        @endforelse
        </tbody>
    </table>
</x-carte>
