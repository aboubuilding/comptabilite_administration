<x-layouts.app :titre="$beneficiaire->nom" :fil="['Bénéficiaires' => route('referentiels.index', 'beneficiaires')]">
    <x-carte titre="Identité">
        <dl class="fiche">
            <dt>Code</dt><dd>{{ $beneficiaire->code }}</dd><dt>Type</dt><dd>{{ \App\Models\Beneficiaire::TYPES[$beneficiaire->type] ?? $beneficiaire->type }}</dd>
            <dt>Identifiant</dt><dd>{{ $beneficiaire->identifiant ?: '—' }}</dd><dt>Téléphone</dt><dd>{{ $beneficiaire->telephone ?: '—' }}</dd>
            <dt>Adresse</dt><dd>{{ $beneficiaire->adresse ?: '—' }}</dd><dt>État</dt><dd>{{ $beneficiaire->actif ? 'Actif' : 'Inactif' }}</dd>
        </dl>
    </x-carte>
    @if ($voirExecution)
        <x-filtres :reset="route('beneficiaires.show', $beneficiaire)">
            <x-champ nom="exercice_id" libelle="Exercice" :options="$exercices" :valeur="request('exercice_id')" vide="Tous" col="col-md-2" />
            <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="request('direction_id')" vide="Toutes" col="col-md-4" />
            <x-champ nom="ptba_id" libelle="PTBA" :options="$ptbas" :valeur="request('ptba_id')" vide="Tous" col="col-md-3" />
        </x-filtres>
        <div class="row g-2 mb-3">
            <x-kpi libelle="Engagé" :valeur="\App\Support\Argent::format($engage)" col="col-md-4" />
            <x-kpi libelle="Décaissé" :valeur="\App\Support\Argent::format($paye)" col="col-md-4" />
            <x-kpi libelle="Engagé non décaissé" :valeur="\App\Support\Argent::format($reste)" col="col-md-4" />
        </div>
        <x-carte titre="Dépenses" :corps="false"><table class="table table-sm" data-testid="depenses-beneficiaire"><thead><tr><th>Référence</th><th>Rattachement</th><th>Objet</th><th class="montant">Engagé</th><th class="montant">Ordonnancé</th><th class="montant">Décaissé</th></tr></thead><tbody>
            @forelse ($depenses as $e)<tr><td><a href="{{ route('depenses.show', $e) }}">{{ $e->reference }}</a></td><td>{{ $e->ptba?->code ?? 'Hors PTBA' }}</td><td>{{ $e->objet }}</td><td class="montant">@nombre($montants[$e->id]['engage'])</td><td class="montant">@nombre($montants[$e->id]['mandate'])</td><td class="montant">@nombre($montants[$e->id]['paye'])</td></tr>@empty<tr><td colspan="6" class="text-muted">Aucune dépense.</td></tr>@endforelse
        </tbody></table></x-carte>
    @endif
</x-layouts.app>
