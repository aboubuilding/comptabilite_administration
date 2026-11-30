@use('App\Support\Argent')
<x-layouts.app :titre="'Marché '.$marche->reference" :fil="['Marchés' => route('marches.index')]">
    @php $action = route('marches.action', $marche); $faites = $marche->etapes->keyBy('numero'); $prochaine = $marche->etapes->count() + 1; $transitions = \App\Models\Marche::TRANSITIONS[$marche->statut]; @endphp
    <x-slot:actions>@if ($gerer)<a class="btn btn-sm btn-outline-secondary" href="{{ route('marches.edit', $marche) }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</a>@endif</x-slot:actions>
    <x-carte>
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
            <div><div class="fw-bold fs-5">{{ $marche->objet }}</div><div class="small text-muted">{{ \App\Models\Marche::TYPES[$marche->type] }} · {{ $marche->mode_passation }} · exercice {{ $marche->exercice->annee }} @if ($marche->ligne)· ligne {{ $marche->ligne->code }}@endif</div>
                @if ($rattachement)<div class="small"><i aria-hidden="true" class="bi bi-diagram-3"></i> Activité : @if ($rattachement['composante']){{ $rattachement['composante']->code }} › @endif{{ $rattachement['activite']->code }} — {{ $rattachement['activite']->libelle }}</div>@endif</div>
            <div class="text-end small"><x-statut :statut="$marche->statut" :libelles="\App\Models\Marche::STATUTS" /><div>Titulaire : <a href="{{ route('fournisseurs.show', $marche->fournisseur) }}">{{ $marche->fournisseur->raison_sociale }}</a></div><div>@date($marche->date_debut) → @date($marche->date_fin)</div></div>
        </div>
        <ol class="frise" data-testid="frise">@foreach (\App\Models\MarcheEtape::NUMEROS as $n => $l)<li class="{{ isset($faites[$n]) ? 'fait' : '' }}">{{ $n }}. {{ $l }}@if (isset($faites[$n]))<br>@date($faites[$n]->date_etape) {{ $faites[$n]->reference }}@endif</li>@endforeach</ol>
        @if ($gerer && ($prochaine <= 4 || $transitions))
            <div class="d-flex gap-2 flex-wrap mt-3">
                @if ($prochaine <= 4)<x-bouton-modale cible="franchir-etape" icone="flag">Franchir l'étape « {{ \App\Models\MarcheEtape::NUMEROS[$prochaine] }} »</x-bouton-modale>@endif
                @if ($transitions)<x-bouton-modale cible="statut-marche" icone="arrow-left-right" classe="btn btn-sm btn-outline-secondary">Changer le statut</x-bouton-modale>@endif
            </div>
        @endif
        @if ($marche->motif_statut)<p class="small mt-2 mb-0">Motif : {{ $marche->motif_statut }}</p>@endif
    </x-carte>
    <x-carte titre="Avancement de l'exécution">
        <x-avancement :base="$plafond" :engage="$suivi['engage']" :mandate="$suivi['mandate']" :paye="$suivi['paye']" data-testid="avancement-marche" />
    </x-carte>
    <div class="row g-2 mb-3">
        <x-kpi libelle="Plafond (marché et avenants)" :valeur="Argent::format($plafond)" /><x-kpi libelle="Engagé" :valeur="Argent::format($engage)" :detail="'Reste à engager : '.Argent::format($reste)" />
        <x-kpi libelle="Facturé" :valeur="Argent::format($facture)" /><x-kpi libelle="Payé" :valeur="Argent::format($paye)" />
    </div>
    <div class="row">
        <div class="col-lg-6"><x-carte titre="Avenants">
            @if ($gerer)<x-slot:actions><x-bouton-modale cible="ajouter-avenant" icone="plus-lg" classe="btn btn-sm btn-outline-primary">Ajouter un avenant</x-bouton-modale></x-slot:actions>
            @endif
            @forelse ($marche->avenants as $a)<div class="border-bottom py-1 small"><strong>{{ $a->numero }}</strong> · @date($a->date_avenant) · @montant($a->montant) — {{ $a->motif }}</div>@empty<p class="text-muted small mb-0">Aucun avenant.</p>@endforelse
        </x-carte></div>
        <div class="col-lg-6"><x-carte titre="Factures">
            @if ($gerer)<x-slot:actions><x-bouton-modale cible="ajouter-facture" icone="receipt" classe="btn btn-sm btn-outline-primary">Enregistrer une facture</x-bouton-modale></x-slot:actions>
            @endif
            @forelse ($marche->factures as $f)
                <div class="border-bottom py-1 small d-flex justify-content-between gap-2 flex-wrap"><span><strong>{{ $f->numero }}</strong> · @date($f->date_facture) · @montant($f->montant) @if ($f->statut === 'annulee')<span class="badge text-bg-dark">Annulée : {{ $f->motif_annulation }}</span>@endif</span>
                    @if ($gerer && $f->statut !== 'annulee')
                        <x-bouton-modale :cible="'annuler-facture-'.$f->id" icone="slash-circle" classe="btn btn-sm btn-outline-danger">Annuler</x-bouton-modale>
                        <x-modale :modale-id="'annuler-facture-'.$f->id" :titre="'Annuler la facture '.$f->numero" icone="slash-circle" :action="route('factures.annuler', $f)" bouton="Confirmer l'annulation" couleur="danger">
                            <x-champ nom="motif" libelle="Motif" requis minlength="5" col="col-12" />
                        </x-modale>
                    @endif</div>
            @empty<p class="text-muted small mb-0">Aucune facture.</p>@endforelse
        </x-carte></div>
    </div>
    <x-carte titre="Livrables" :corps="false">
        @if ($gerer)<x-slot:actions><x-bouton-modale cible="ajouter-livrable" icone="plus-lg" classe="btn btn-sm btn-outline-primary">Ajouter un livrable</x-bouton-modale></x-slot:actions>
            @endif
        @include('marches.table-livrables', ['livrables' => $marche->livrables, 'avecMarche' => false])
    </x-carte>
    <div class="row">
        <div class="col-lg-6"><x-carte titre="Engagements et mandats liés" :corps="false"><table class="table table-sm"><tbody>
            @forelse ($engagements as $e)<tr><td><a href="{{ route('engagements.show', $e) }}">{{ $e->reference }}</a></td><td class="montant">@montant($e->montant)</td><td><x-statut :statut="$e->statut" /></td></tr>
                @foreach ($e->mandatements as $m)<tr><td class="ps-4"><a href="{{ route('mandatements.show', $m) }}">{{ $m->reference }}</a></td><td class="montant">@montant($m->montant)</td><td><x-statut :statut="$m->statut" /></td></tr>@endforeach
            @empty<tr><td class="text-muted">Aucun engagement lié.</td></tr>@endforelse
        </tbody></table></x-carte>
        <x-carte titre="Paiements liés" :corps="false"><table class="table table-sm"><tbody>@forelse ($paiements as $p)<tr><td><a href="{{ route('decaissements.show', $p) }}">{{ $p->reference }}</a></td><td class="montant">@montant($p->montant)</td><td><x-statut :statut="$p->statut" /></td></tr>@empty<tr><td class="text-muted">Aucun paiement.</td></tr>@endforelse</tbody></table></x-carte></div>
        <div class="col-lg-6"><x-pieces :objet="$marche" titre="Pièces du marché" :categories="['contrat' => 'Contrat ou bon de commande', 'passation' => 'Pièce de passation', 'justificatif' => 'Autre pièce']" /></div>
    </div>

    @if ($gerer)
        @if ($prochaine <= 4)
            <x-modale modale-id="franchir-etape" :titre="'Étape : '.\App\Models\MarcheEtape::NUMEROS[$prochaine]" icone="flag" :action="$action" :caches="['action' => 'etape']" bouton="Franchir l'étape">
                <x-champ nom="date_etape" libelle="Date de l'étape" type="date" :valeur="today()" requis />
                <x-champ nom="reference" libelle="Référence (avis, PV, ordre de service)" />
                <x-champ nom="observation" libelle="Observation" />
            </x-modale>
        @endif
        @if ($transitions)
            <x-modale modale-id="statut-marche" titre="Changer le statut du marché" icone="arrow-left-right" :action="$action" :caches="['action' => 'statut']" bouton="Appliquer">
                <x-champ nom="statut" libelle="Nouveau statut" :options="collect($transitions)->mapWithKeys(fn ($s) => [$s => \App\Models\Marche::STATUTS[$s]])" requis />
                <x-champ nom="motif" libelle="Motif (résiliation, annulation)" />
            </x-modale>
        @endif
        <x-modale modale-id="ajouter-avenant" titre="Ajouter un avenant" icone="plus-circle" :action="$action" :caches="['action' => 'avenant']" bouton="Ajouter">
            <x-champ nom="numero" libelle="N° de l'avenant" requis />
            <x-champ nom="montant" libelle="Montant (positif ou négatif)" type="montant" requis />
            <x-champ nom="date_avenant" libelle="Date" type="date" :valeur="today()" requis />
            <x-champ nom="motif" libelle="Motif" requis />
        </x-modale>
        <x-modale modale-id="ajouter-facture" titre="Enregistrer une facture" icone="receipt" :action="$action" :caches="['action' => 'facture']">
            <x-champ nom="numero" libelle="N° de facture" requis />
            <x-champ nom="date_facture" libelle="Date" type="date" :valeur="today()" requis />
            <x-champ nom="montant" libelle="Montant" type="montant" requis />
        </x-modale>
        <x-modale modale-id="ajouter-livrable" titre="Ajouter un livrable attendu" icone="box-seam" :action="$action" :caches="['action' => 'livrable']" bouton="Ajouter">
            <x-champ nom="intitule" libelle="Intitulé du livrable" requis />
            <x-champ nom="date_prevue" libelle="Date prévue" type="date" />
        </x-modale>
    @endif
</x-layouts.app>
