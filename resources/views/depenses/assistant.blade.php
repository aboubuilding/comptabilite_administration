@php
    $etapes = [['Imputation budgétaire', 'calculator'], ['Objet et informations', 'card-text'], ['Première saisie : '.$phase->libelle, 'pen'], ['Vérification', 'check2-square']];
    $parites = $devises->mapWithKeys(fn ($d) => [$d->id => $d->parite === null || $d->reference ? '' : \App\Support\Argent::formatCours($d->parite)]);
    $reference = $devises->firstWhere('reference', true);
@endphp
<x-layouts.app titre="Nouvelle dépense" :fil="['Dépenses' => route('depenses.index')]">
    <div class="alert alert-light border small" data-testid="circuit-applique">
        <i aria-hidden="true" class="bi bi-signpost-2"></i> Circuit appliqué : <strong>{{ $version->circuit->libelle }}</strong> (version {{ $version->numero }}) —
        @foreach ($version->phases as $p){{ $p->libelle }}@if ($p->validation_requise) <span class="badge text-bg-warning">validation</span>@endif{{ $loop->last ? '' : ' → ' }}@endforeach.
        La première saisie est « {{ $phase->libelle }} ». Seul le décaissement consomme les crédits.
    </div>
    @if ($contexte)<div class="alert alert-info small"><i aria-hidden="true" class="bi bi-diagram-3"></i> Dépense de l'activité <strong>{{ $contexte->code }} — {{ $contexte->libelle }}</strong>.</div>@endif
    @if ($ptbas->isEmpty())<div class="alert alert-warning">Aucun PTBA en cours d'exécution : aucune dépense du PTBA ne peut être saisie.</div>@endif

    <form method="POST" action="{{ route('depenses.store') }}" enctype="multipart/form-data" data-ajax data-assistant novalidate>
        @csrf
        <input type="hidden" name="jeton" value="{{ $jeton }}">

        <ol class="nav nav-pills nav-fill gap-2 mb-3" data-etapes>
            @foreach ($etapes as [$titre, $icone])
                <li class="nav-item"><button type="button" class="nav-link border w-100" data-aller="{{ $loop->index }}"><i aria-hidden="true" class="bi bi-{{ $icone }}"></i> {{ $loop->iteration }}. {{ $titre }}</button></li>
            @endforeach
        </ol>
        <div class="alert alert-warning small" role="alert" data-message-etape hidden></div>

        <section data-etape class="row g-3">
            <x-groupe titre="Imputation budgétaire" icone="calculator">
                <div class="col-md-6">
                    <label class="form-label small fw-bold mb-1" for="c-ptba">PTBA <span class="text-danger">*</span></label>
                    <select class="form-select" id="c-ptba" name="ptba" data-ptba data-url="{{ route('depenses.imputation', ['ptba' => '__PTBA__']) }}">
                        <option value="">— Choisir un PTBA —</option>
                        @foreach ($ptbas as $p)<option value="{{ $p->id }}" @selected($ptba?->id === $p->id)>{{ $p->code }} — {{ $p->intitule }}</option>@endforeach
                    </select>
                </div>
                <x-champ nom="devise_id" libelle="Devise des montants" :options="$devises->mapWithKeys(fn ($d) => [$d->id => $d->code.' — '.$d->libelle])" :valeur="$reference?->id" :vide="false"
                         data-devise :data-parites="$parites->toJson()" :data-reference="$reference?->id" />
                <x-champ nom="taux" libelle="Taux de change (FCFA pour 1 unité)" data-taux aide="Prérempli par la parité de la devise, modifiable." />
                <div class="col-12 row g-3 m-0 p-0" data-imputation>
                    @if ($ptba)@include('depenses._activites')@else<div class="col-12 text-muted small">Choisissez un PTBA pour voir ses activités et les montants disponibles.</div>@endif
                </div>
                <div class="col-12 text-end"><span class="small text-muted">Montant total de la dépense</span> <strong class="fs-5" data-total data-testid="total-pris">0 FCFA</strong></div>
            </x-groupe>
        </section>

        <section data-etape class="row g-3">
            <x-groupe titre="Objet de la dépense" icone="card-text">
                <x-champ nom="objet" libelle="Objet" requis />
                <x-champ nom="description" libelle="Description" type="textarea" />
            </x-groupe>
            <x-groupe titre="Bénéficiaire (facultatif)" icone="truck">
                <x-champ nom="fournisseur_id" libelle="Fournisseur" :options="$fournisseurs" />
                <x-champ nom="beneficiaire_id" libelle="Ou bénéficiaire enregistré" :options="$beneficiaires" />
                <x-champ nom="beneficiaire" libelle="Ou autre bénéficiaire (texte libre)" />
            </x-groupe>
            <x-groupe titre="Élément d'exécution (facultatif : un TDR ou un marché)" icone="link-45deg">
                <div class="col-md-6">
                    <label class="form-label small fw-bold mb-1" for="c-tdr_id">TDR</label>
                    <select class="form-select" id="c-tdr_id" name="tdr_id">
                        <option value="">— Aucun —</option>
                        @foreach ($tdrs as $t)<option value="{{ $t['id'] }}" data-activite="{{ $t['activite'] }}" @selected($tdrChoisi === $t['id'])>{{ $t['libelle'] }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold mb-1" for="c-marche_id">Marché, contrat ou bon de commande</label>
                    <select class="form-select" id="c-marche_id" name="marche_id">
                        <option value="">— Aucun —</option>
                        @foreach ($marches as $m)<option value="{{ $m->id }}" data-activite="{{ $m->activite_element_id }}" data-fournisseur="{{ $m->fournisseur_id }}">{{ $m->reference }} — {{ \Illuminate\Support\Str::limit($m->objet, 50) }} ({{ $m->fournisseur->raison_sociale }})</option>@endforeach
                    </select>
                </div>
            </x-groupe>
        </section>

        <section data-etape class="row g-3">
            <x-groupe :titre="'Première saisie : '.$phase->libelle" icone="pen" :aide="$phase->validation_requise ? 'Cette phase exige une validation : la saisie comptera une fois validée par un autre utilisateur.' : null">
                @include('depenses._saisie', ['phase' => $phase, 'ventile' => true])
            </x-groupe>
        </section>

        <section data-etape class="row g-3">
            <x-groupe titre="Vérification avant enregistrement" icone="check2-square">
                <div class="col-12" data-recapitulatif data-testid="recapitulatif"></div>
            </x-groupe>
        </section>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-outline-secondary" data-precedent hidden><i aria-hidden="true" class="bi bi-arrow-left"></i> Précédent</button>
            <button type="button" class="btn btn-primary" data-suivant><i aria-hidden="true" class="bi bi-arrow-right"></i> Suivant</button>
            <button class="btn btn-success" data-enregistrer><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer la dépense</button>
            <a class="btn btn-outline-secondary ms-auto" href="{{ route('depenses.index') }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
