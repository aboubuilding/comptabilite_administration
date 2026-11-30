<x-layouts.app :titre="$engagement ? 'Modifier '.$engagement->reference : ($hors ? 'Nouvelle dépense hors PTBA' : 'Nouvel engagement')" :fil="[($hors ? 'Dépenses hors PTBA' : 'Engagements') => route('engagements.index', $hors ? ['rattachement' => 'hors_ptba'] : [])]">
    @if ($contexte)<div class="alert alert-info small"><i aria-hidden="true" class="bi bi-diagram-3"></i> Dépense de l'activité <strong>{{ $contexte->code }} — {{ $contexte->libelle }}</strong> : seules ses lignes sont proposées.</div>@endif
    @if ($credits->isEmpty())<div class="alert alert-warning">Aucun crédit disponible : {{ $hors ? 'créez d\'abord des lignes hors PTBA avec leurs crédits' : 'les activités d\'un PTBA en cours doivent d\'abord être budgétées' }}.</div>@endif
    <form method="POST" action="{{ $engagement ? route('engagements.update', $engagement) : route('engagements.store') }}" class="row g-3">
        @csrf @if ($engagement) @method('PUT') @endif
        <input type="hidden" name="jeton" value="{{ $jeton }}">
        <x-groupe titre="Imputation budgétaire" icone="calculator">
            <x-champ nom="credit" libelle="Ligne budgétaire et source de financement" :options="$credits" :valeur="$creditChoisi" requis />
            <x-champ nom="montant" libelle="Montant (FCFA)" type="montant" :valeur="$engagement?->montant" requis />
            <x-champ nom="date_engagement" libelle="Date d'engagement" type="date" :valeur="$engagement?->date_engagement ?? today()" requis />
            @if ($hors)
                <x-champ nom="direction_id" libelle="Direction bénéficiaire" :options="$directions" :valeur="$engagement?->direction_id" aide="Vide : direction de la ligne." />
                <x-champ nom="categorie_depense_id" libelle="Catégorie (si la ligne n'en impose pas)" :options="$categories" :valeur="$engagement?->categorie_depense_id" />
            @endif
        </x-groupe>
        <x-groupe titre="Objet de la dépense" icone="card-text">
            <x-champ nom="objet" libelle="Objet" :valeur="$engagement?->objet" requis />
            <x-champ nom="description" libelle="Description" type="textarea" :valeur="$engagement?->description" />
        </x-groupe>
        <x-groupe titre="Bénéficiaire" icone="truck">
            <x-champ nom="fournisseur_id" libelle="Fournisseur" :options="$fournisseurs" :valeur="$engagement?->fournisseur_id" />
            <x-champ nom="beneficiaire" libelle="Ou autre bénéficiaire" :valeur="$engagement && ! $engagement->fournisseur_id ? $engagement->beneficiaire : null" />
        </x-groupe>
        <x-groupe titre="Élément d'exécution (facultatif : un TDR ou un marché)" icone="link-45deg">
            @unless ($hors)<x-champ nom="tdr_id" libelle="TDR" :options="$tdrs" :valeur="$tdrChoisi" vide="— Aucun —" />@endunless
            <x-champ nom="marche_id" libelle="Marché, contrat ou bon de commande" :options="$marches" :valeur="$engagement?->marche_id" vide="— Aucun —" />
        </x-groupe>
        <x-groupe titre="Programme d'investissement public (PIP)" icone="diagram-3">
            <x-champ nom="inscrit_pip" libelle="Inscription au PIP" :options="['1' => 'Inscrit au PIP', '0' => 'Hors PIP']" :valeur="$engagement ? ($engagement->inscrit_pip ? '1' : '0') : null" vide="Selon l'activité (hors PIP par défaut)" />
            <x-champ nom="rubrique_pip_id" libelle="Rubrique PIP" :options="$rubriques" :valeur="$engagement?->rubrique_pip_id" />
        </x-groupe>
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer</button>
            <a class="btn btn-outline-secondary" href="{{ route('engagements.index', $hors ? ['rattachement' => 'hors_ptba'] : []) }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
