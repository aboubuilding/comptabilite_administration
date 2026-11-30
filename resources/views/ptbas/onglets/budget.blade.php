@use('App\Support\Argent')
@php
    $totalAnnonce = Argent::somme($annonces->pluck('montant'));
    $totalCouts = Argent::somme($couts->pluck('cout_prevu'));
    $affichees = $sources->filter(fn ($s) => $annonces->contains('source_id', $s->id) || $credits->contains('source_id', $s->id));
@endphp
<x-carte titre="Budget et contributions par source" :corps="false">
    @if ($modifiable)
        <x-slot:actions><x-bouton-modale cible="definir-budget" icone="pencil-square">Définir le budget et les contributions</x-bouton-modale></x-slot:actions>
    @endif
    <table class="table table-sm align-middle" data-testid="financements-ptba">
        <thead><tr><th>Source</th><th class="montant">Contribution annoncée</th><th class="montant">Part</th><th class="montant">Réparti sur les lignes</th><th class="montant">Engagé</th><th class="montant">Mandaté</th><th class="montant">Décaissé</th><th class="montant">Disponible</th></tr></thead>
        <tbody>
        @forelse ($affichees as $s)
            @php $a = $annonces->firstWhere('source_id', $s->id)?->montant; $reparti = Argent::somme($credits->where('source_id', $s->id)->pluck('montant')); $x = $parSource[$s->id] ?? null; @endphp
            <tr><td><strong>{{ $s->code }}</strong> <span class="small text-muted">{{ $s->libelle }}</span></td>
                <td class="montant">@nombre($a)</td><td class="montant">@taux(Argent::taux($a ?? '0', $version->budget_total))</td><td class="montant">@nombre($reparti)</td>
                <td class="montant">@nombre($x['engage'] ?? '0')</td><td class="montant">@nombre($x['mandate'] ?? '0')</td><td class="montant">@nombre($x['paye'] ?? '0')</td><td class="montant">@nombre($x['disponible'] ?? '0')</td></tr>
        @empty
            <tr><td colspan="8" class="text-muted">Aucune contribution ni ligne budgétaire.</td></tr>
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
<x-carte titre="Lignes budgétaires des activités" :corps="false">
    @if ($modifiable)
        <x-slot:actions><a class="btn btn-sm btn-primary" href="{{ route('ptbas.lignes.create', [$ptba, 'version' => $version->id]) }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Ajouter une ligne budgétaire</a></x-slot:actions>
    @endif
    <table class="table table-sm align-middle" data-testid="lignes-budgetaires">
        <thead><tr><th>Composante / activité</th><th>Ligne</th><th class="montant">Coût prévu</th><th class="montant">Crédits financés</th><th>Sources</th><th></th></tr></thead>
        <tbody>
        @forelse ($couts->sortBy('ligne.code') as $c)
            @php
                $cr = $credits->where('ligne_budgetaire_id', $c->ligne_budgetaire_id);
                $rattachement = $noeuds->firstWhere('ptba_element_id', $c->ligne->ptba_element_id);
                $composante = $rattachement;
                while ($composante && $composante->element->type !== 'composante') { $composante = $noeuds->firstWhere('ptba_element_id', $composante->parent_element_id); }
            @endphp
            <tr><td class="small">{{ $composante ? $composante->code.' · ' : '' }}{{ $rattachement ? $rattachement->code.' — '.$rattachement->libelle : 'Hors activité' }}</td>
                <td><strong>{{ $c->ligne->code }}</strong> {{ $c->ligne->libelle }}</td>
                <td class="montant">@nombre($c->cout_prevu)</td><td class="montant">@nombre(Argent::somme($cr->pluck('montant')))</td>
                <td class="small">@foreach ($cr as $x)<span class="badge text-bg-light border">{{ $sources[$x->source_id]->code }} : @nombre($x->montant)</span> @endforeach</td>
                <td class="text-end text-nowrap">
                    @if ($modifiable)
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('ptbas.lignes.edit', [$ptba, $c->ligne_budgetaire_id, 'version' => $version->id]) }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</a>
                        <form method="POST" action="{{ route('ptbas.lignes.destroy', [$ptba, $c->ligne_budgetaire_id]) }}" class="d-inline" data-confirm="Retirer cette ligne de la version ?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i aria-hidden="true" class="bi bi-trash"></i> Retirer</button></form>
                    @endif
                </td></tr>
        @empty
            <tr><td colspan="6" class="text-muted">Aucune ligne budgétaire.</td></tr>
        @endforelse
        <tr class="total"><td colspan="2">Total</td><td class="montant">@nombre($totalCouts)</td><td class="montant">@nombre($totalCredits)</td><td colspan="2"></td></tr>
        </tbody>
    </table>
</x-carte>
