<x-layouts.app :titre="$fournisseur->raison_sociale" :fil="['Fournisseurs' => route('referentiels.index', 'fournisseurs')]">
    <div class="row">
        <div class="col-lg-7"><x-carte titre="Identité">
            <dl class="fiche">
                <dt>Code</dt><dd>{{ $fournisseur->code }}</dd><dt>Nom commercial</dt><dd>{{ $fournisseur->nom_commercial ?: '—' }}</dd>
                <dt>Identifiant fiscal</dt><dd>{{ $fournisseur->identifiant_fiscal ?: '—' }}</dd><dt>Type</dt><dd>{{ \App\Models\Fournisseur::TYPES[$fournisseur->type] ?? $fournisseur->type }}</dd>
                <dt>Adresse</dt><dd>{{ $fournisseur->adresse ?: '—' }}</dd><dt>Contact</dt><dd>{{ implode(' · ', array_filter([$fournisseur->contact, $fournisseur->telephone, $fournisseur->email])) ?: '—' }}</dd>
                <dt>État</dt><dd>{{ $fournisseur->actif ? 'Actif' : 'Inactif' }}</dd>
            </dl>
        </x-carte></div>
        <div class="col-lg-5"><x-carte titre="Coordonnées bancaires">
            @can('fournisseurs.coordonnees_bancaires')
                @if (session('coordonnees'))
                    <dl class="fiche" data-testid="coordonnees"><dt>Banque</dt><dd>{{ session('coordonnees')['banque'] ?: '—' }}</dd><dt>Compte</dt><dd class="font-monospace">{{ session('coordonnees')['compte'] ?: '—' }}</dd></dl>
                    <x-bouton-modale cible="coordonnees-bancaires" icone="pencil" class="mt-2">Modifier les coordonnées</x-bouton-modale>
                    <x-modale modale-id="coordonnees-bancaires" titre="Coordonnées bancaires" icone="bank" :action="route('fournisseurs.coordonnees.update', $fournisseur)" methode="PUT">
                        <x-champ nom="banque" libelle="Banque" :valeur="session('coordonnees')['banque']" />
                        <x-champ nom="compte_bancaire" libelle="Numéro de compte" :valeur="session('coordonnees')['compte']" />
                    </x-modale>
                @else
                    <p class="small text-muted">Chiffrées en base. Chaque consultation est journalisée.</p>
                    <form method="POST" action="{{ route('fournisseurs.coordonnees', $fournisseur) }}">@csrf<button class="btn btn-outline-primary btn-sm"><i aria-hidden="true" class="bi bi-eye"></i> Afficher</button></form>
                @endif
            @else
                <p class="small text-muted mb-0">Accès soumis à une permission dédiée.</p>
            @endcan
        </x-carte></div>
    </div>
    @if ($voirExecution)
        <x-filtres>
            <x-champ nom="exercice_id" libelle="Exercice" :options="$exercices" :valeur="request('exercice_id')" vide="Tous" col="col-md-2" />
            <x-champ nom="direction_id" libelle="Direction" :options="$directions" :valeur="request('direction_id')" vide="Toutes" col="col-md-4" />
            <x-champ nom="ptba_id" libelle="PTBA" :options="$ptbas" :valeur="request('ptba_id')" vide="Tous" col="col-md-3" />
        </x-filtres>
        <div class="row g-2 mb-3">
            <x-kpi libelle="Engagé (net)" :valeur="\App\Support\Argent::format($engage)" col="col-md-4" />
            <x-kpi libelle="Payé (confirmé)" :valeur="\App\Support\Argent::format($paye)" col="col-md-4" />
            <x-kpi libelle="Restant à payer" :valeur="\App\Support\Argent::format($reste)" col="col-md-4" />
        </div>
        <x-carte titre="Engagements" :corps="false"><table class="table table-sm"><thead><tr><th>Référence</th><th>Date</th><th>Rattachement</th><th>Objet</th><th class="montant">Montant</th><th>Statut</th></tr></thead><tbody>
            @forelse ($engagements as $e)<tr><td><a href="{{ route('engagements.show', $e) }}">{{ $e->reference }}</a></td><td>@date($e->date_engagement)</td><td>{{ $e->ptba?->code ?? 'Hors PTBA' }}</td><td>{{ $e->objet }}</td><td class="montant">@montant($e->montant)</td><td><x-statut :statut="$e->statut" /></td></tr>@empty<tr><td colspan="6" class="text-muted">Aucun engagement.</td></tr>@endforelse
        </tbody></table></x-carte>
        <div class="row">
            <div class="col-lg-6"><x-carte titre="Mandats" :corps="false"><table class="table table-sm"><tbody>
                @forelse ($mandats as $m)<tr><td><a href="{{ route('mandatements.show', $m) }}">{{ $m->reference }}</a></td><td class="montant">@montant($m->montant)</td><td><x-statut :statut="$m->statut" /></td></tr>@empty<tr><td class="text-muted">Aucun mandat.</td></tr>@endforelse
            </tbody></table></x-carte></div>
            <div class="col-lg-6"><x-carte titre="Paiements" :corps="false"><table class="table table-sm"><tbody>
                @forelse ($paiements as $p)<tr><td><a href="{{ route('decaissements.show', $p) }}">{{ $p->reference }}</a></td><td>@date($p->date_paiement)</td><td class="montant">@montant($p->montant)</td><td><x-statut :statut="$p->statut" /></td></tr>@empty<tr><td class="text-muted">Aucun paiement.</td></tr>@endforelse
            </tbody></table></x-carte></div>
        </div>
    @endif
    @if ($marches->isNotEmpty() || $factures->isNotEmpty())
        <div class="row">
            <div class="col-lg-6"><x-carte titre="Marchés, contrats et bons de commande" :corps="false"><table class="table table-sm"><tbody>
                @foreach ($marches as $m)<tr><td><a href="{{ route('marches.show', $m) }}">{{ $m->reference }}</a><div class="small">{{ \App\Models\Marche::TYPES[$m->type] }} — {{ $m->objet }}</div></td><td class="montant">@montant($m->montant)</td></tr>@endforeach
            </tbody></table></x-carte></div>
            <div class="col-lg-6"><x-carte titre="Factures" :corps="false"><table class="table table-sm"><tbody>
                @foreach ($factures as $f)<tr><td>{{ $f->numero }} <span class="small text-muted">{{ $f->marche->reference }}</span></td><td class="montant">@montant($f->montant)</td></tr>@endforeach
            </tbody></table></x-carte></div>
        </div>
    @endif
</x-layouts.app>
