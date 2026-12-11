@use('App\Support\Argent')
<x-layouts.app :titre="$tdr->reference.' — '.$tdr->titre" :fil="['TDR' => route('tdrs.index'), $tdr->reference => null]">
    <x-slot:actions>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('tdrs.pdf', $tdr) }}"><i aria-hidden="true" class="bi bi-file-earmark-pdf"></i> PDF</a>
        @if ($gerer)
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('tdrs.edit', $tdr) }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</a>
            <x-bouton-modale cible="annuler-tdr" icone="x-octagon" classe="btn btn-sm btn-outline-danger">Annuler le TDR</x-bouton-modale>
        @endif
        @if ($peutEngager)<a class="btn btn-sm btn-primary" href="{{ route('depenses.create', ['tdr' => $tdr->id]) }}"><i aria-hidden="true" class="bi bi-pen"></i> Nouvelle dépense sur ce TDR</a>@endif
    </x-slot:actions>

    @if (! $tdr->estActif())<div class="alert alert-secondary">TDR annulé le {{ $tdr->annule_le?->format('d/m/Y H:i') }} : {{ $tdr->motif_annulation }}</div>@endif

    <x-carte titre="Avancement de l'exécution">
        <x-avancement :base="$tdr->montant" :engage="$suivi['engage']" :mandate="$suivi['mandate']" :paye="$suivi['paye']" data-testid="avancement-tdr" />
    </x-carte>
    <div class="row g-2 mb-3">
        <x-kpi libelle="Montant du TDR" :valeur="Argent::format($tdr->montant)" />
        <x-kpi libelle="Engagé" :valeur="Argent::format($suivi['engage'])" />
        <x-kpi libelle="Décaissé" :valeur="Argent::format($suivi['paye'])" />
        <x-kpi libelle="Reste à décaisser" :valeur="Argent::format($reste)" detail="Montant − décaissé (en attente compris)" />
    </div>

    <div class="row">
        <div class="col-lg-7">
            <x-carte titre="Fiche">
                <dl class="fiche">
                    <dt>PTBA</dt><dd><a href="{{ route('ptbas.show', $tdr->ptba) }}">{{ $tdr->ptba->code }}</a> · exercice {{ $tdr->ptba->exercice->annee }}</dd>
                    @if ($rattachement)
                        @if ($rattachement['composante'])<dt>Composante</dt><dd>{{ $rattachement['composante']->code }} — {{ $rattachement['composante']->libelle }}</dd>@endif
                        <dt>Activité</dt><dd><a href="{{ route('ptbas.elements.show', [$tdr->ptba, $tdr->activite_element_id, 'version' => $tdr->ptba->version_en_vigueur_id]) }}">{{ $rattachement['activite']->code }} — {{ $rattachement['activite']->libelle }}</a></dd>
                    @endif
                    <dt>Période</dt><dd>@date($tdr->date_debut) → @date($tdr->date_fin)</dd>
                    <dt>Responsable</dt><dd>{{ $tdr->responsable?->name ?? '—' }}</dd>
                </dl>
            </x-carte>
            <x-carte titre="Termes de référence">
                @foreach (\App\Models\Tdr::RUBRIQUES as $nom => $libelle)
                    <h3 class="h6 mb-1">{{ $libelle }}</h3>
                    <p class="mb-3" style="white-space: pre-line">{{ $tdr->{$nom} ?: '—' }}</p>
                @endforeach
            </x-carte>
        </div>
        <div class="col-lg-5"><x-pieces :objet="$tdr" titre="Fichier du TDR et pièces" :categories="['tdr' => 'Fichier du TDR', 'justificatif' => 'Autre pièce']" /></div>
    </div>

    <x-carte titre="Dépenses rattachées" :corps="false">
        <table class="table table-sm align-middle" data-testid="depenses-tdr">
            <thead><tr><th>Référence</th><th>Objet / bénéficiaire</th><th>Imputation</th><th class="montant">Engagé</th><th class="montant">Ordonnancé</th><th class="montant">Décaissé</th></tr></thead>
            <tbody>
            @forelse ($depenses as $e)
                <tr><td><a href="{{ route('depenses.show', $e) }}">{{ $e->reference }}</a></td><td>{{ $e->objet }}<div class="small text-muted">{{ $e->beneficiaire }}</div></td>
                    <td class="small">{{ $e->ligne->code }} · {{ $e->codesSources() }}</td><td class="montant">@nombre($montants[$e->id]['engage'])</td><td class="montant">@nombre($montants[$e->id]['mandate'])</td><td class="montant">@nombre($montants[$e->id]['paye'])</td></tr>
            @empty
                <tr><td colspan="6" class="text-muted">Aucune dépense rattachée.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>

    @if ($gerer)
        <x-modale modale-id="annuler-tdr" titre="Annuler le TDR" icone="x-octagon" :action="route('tdrs.annuler', $tdr)" bouton="Confirmer l'annulation" couleur="danger">
            <x-champ nom="motif" libelle="Motif d'annulation" requis minlength="5" />
        </x-modale>
    @endif
</x-layouts.app>
