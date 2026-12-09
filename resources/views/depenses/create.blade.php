<x-layouts.app :titre="$hors ? 'Nouvelle dépense hors PTBA' : 'Nouvelle dépense'" :fil="['Dépenses' => route('depenses.index', $hors ? ['rattachement' => 'hors_ptba'] : [])]">
    <div class="alert alert-light border small" data-testid="circuit-applique">
        <i aria-hidden="true" class="bi bi-signpost-2"></i> Circuit appliqué : <strong>{{ $version->circuit->libelle }}</strong> (version {{ $version->numero }}) —
        @foreach ($version->phases as $p){{ $p->libelle }}@if ($p->validation_requise) <span class="badge text-bg-warning">validation</span>@endif{{ $loop->last ? '' : ' → ' }}@endforeach.
        La première saisie est « {{ $phase->libelle }} ». Seul le décaissement consomme les crédits.
    </div>
    @if ($contexte)<div class="alert alert-info small"><i aria-hidden="true" class="bi bi-diagram-3"></i> Dépense de l'activité <strong>{{ $contexte->code }} — {{ $contexte->libelle }}</strong> : seules ses lignes sont proposées.</div>@endif
    @if ($credits->isEmpty())<div class="alert alert-warning">Aucun crédit disponible : {{ $hors ? 'créez d\'abord des lignes hors PTBA avec leurs crédits' : 'les activités d\'un PTBA en cours doivent d\'abord être budgétées' }}.</div>@endif
    <form method="POST" action="{{ route('depenses.store') }}" class="row g-3" enctype="multipart/form-data" data-ajax>
        @csrf
        <input type="hidden" name="jeton" value="{{ $jeton }}">
        <x-groupe titre="Imputation budgétaire" icone="calculator">
            <x-champ nom="credit" libelle="Ligne budgétaire et source de financement" :options="$credits" :valeur="$creditChoisi" requis col="col-12" />
            @if ($hors)
                <x-champ nom="direction_id" libelle="Direction bénéficiaire" :options="$directionsListe" aide="Vide : direction de la ligne." />
                <x-champ nom="categorie_depense_id" libelle="Catégorie (si la ligne n'en impose pas)" :options="$categories" />
            @endif
        </x-groupe>
        <x-groupe titre="Objet de la dépense" icone="card-text">
            <x-champ nom="objet" libelle="Objet" requis />
            <x-champ nom="description" libelle="Description" type="textarea" />
        </x-groupe>
        <x-groupe titre="Bénéficiaire" icone="truck">
            <x-champ nom="fournisseur_id" libelle="Fournisseur" :options="$fournisseurs" />
            <x-champ nom="beneficiaire_id" libelle="Ou bénéficiaire enregistré" :options="$beneficiaires" />
            <x-champ nom="beneficiaire" libelle="Ou autre bénéficiaire (texte libre)" />
        </x-groupe>
        <x-groupe titre="Élément d'exécution (facultatif : un TDR ou un marché)" icone="link-45deg">
            @unless ($hors)<x-champ nom="tdr_id" libelle="TDR" :options="$tdrs" :valeur="$tdrChoisi" vide="— Aucun —" />@endunless
            <x-champ nom="marche_id" libelle="Marché, contrat ou bon de commande" :options="$marches" vide="— Aucun —" />
        </x-groupe>
        <x-groupe titre="Programme d'investissement public (PIP)" icone="diagram-3">
            <x-champ nom="inscrit_pip" libelle="Inscription au PIP" :options="['1' => 'Inscrit au PIP', '0' => 'Hors PIP']" vide="Selon l'activité (hors PIP par défaut)" />
            <x-champ nom="rubrique_pip_id" libelle="Rubrique PIP" :options="$rubriques" />
        </x-groupe>
        <x-groupe :titre="'Première saisie : '.$phase->libelle" icone="pen">
            @include('depenses._saisie', ['phase' => $phase, 'comptes' => $comptes, 'factures' => $factures])
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ route('depenses.index', $hors ? ['rattachement' => 'hors_ptba'] : []) }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
