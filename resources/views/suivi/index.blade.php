<x-layouts.app titre="Suivi physique">
    <x-filtres :reset="route('suivi')"><x-champ nom="ptba_id" libelle="PTBA (version en vigueur)" :options="$ptbas" :valeur="$ptba?->id" :vide="false" col="col-md-4" data-auto-submit="1" /></x-filtres>
    @include('suivi._onglets')
    @if (! $ptba)
        <p class="text-muted">Aucun PTBA pour l’exercice actif.</p>
    @else
        <div class="row g-2 mb-3"><x-kpi libelle="Taux d'exécution physique" :valeur="\App\Support\Argent::formatTaux($taux)" detail="Moyenne pondérée par le coût des activités" col="col-md-4" /></div>
        @foreach ($activites as $a)
            @php $noeud = $a['noeud']; @endphp
            <x-carte :titre="$noeud->code.' — '.$noeud->libelle">
                <x-slot:actions>
                    @if ($a['en_retard'])<span class="badge text-bg-danger">En retard</span>@endif
                    <span class="badge text-bg-primary">@taux($a['taux'])</span>
                    <span class="badge text-bg-light border">{{ \App\Models\ElementVersion::STATUTS_EXECUTION[$noeud->statut_execution] }}</span>
                    @if ($peutSaisir)<x-bouton-modale :cible="'statut-activite-'.$noeud->id" icone="flag" classe="btn btn-sm btn-outline-secondary">Statut</x-bouton-modale>@endif
                </x-slot:actions>
                @forelse ($a['indicateurs'] as $i)
                    <div class="border-bottom pb-3 mb-3">
                        <div class="d-flex justify-content-between flex-wrap gap-2"><strong>{{ $i['indicateur']->libelle }}</strong>
                            <span class="small">Prévu à date : <strong>@nombre($i['prevu_a_date'])</strong> · Réalisé : <strong>@nombre($i['realise'])</strong> / cible @nombre($i['cible']) {{ $i['indicateur']->unite }} · Taux : <strong>@taux($i['taux'])</strong> · Date prévue : @date($noeud->date_fin) · Date effective : {{ $i['derniere_date']?->format('d/m/Y') ?? '—' }}</span></div>
                        <div class="progress my-2" style="height:6px"><div class="progress-bar" style="width: {{ $i['taux'] }}%"></div></div>
                        @foreach ($i['indicateur']->realisations as $r)
                            <div class="d-flex justify-content-between gap-2 small border-top py-1 {{ $r->annule_le ? 'text-muted text-decoration-line-through' : '' }}">
                                <span>@date($r->date_effective) — @nombre($r->quantite) — {{ $r->commentaire }} <em>({{ $r->auteur->name }})</em> @foreach ($r->pieces()->get() as $p)<a href="{{ route('pieces.show', $p) }}" aria-label="Pièce {{ $p->nom_original }}"><i aria-hidden="true" class="bi bi-paperclip"></i></a>@endforeach @if ($r->annule_le) Annulée : {{ $r->motif_annulation }}@endif</span>
                                @if ($peutSaisir && ! $r->annule_le)
                                    <span class="d-flex gap-1">
                                        <x-bouton-modale :cible="'piece-realisation-'.$r->id" icone="paperclip" classe="btn btn-sm btn-outline-primary">Joindre</x-bouton-modale>
                                        <x-bouton-modale :cible="'annuler-realisation-'.$r->id" icone="slash-circle" classe="btn btn-sm btn-outline-danger">Annuler</x-bouton-modale>
                                    </span>
                                    <x-modale :modale-id="'piece-realisation-'.$r->id" titre="Joindre un justificatif" icone="paperclip" :action="route('pieces.store', ['Realisation', $r->id])" fichiers :caches="['categorie' => 'justificatif']" bouton="Joindre" icone-bouton="upload">
                                        <x-champ nom="fichier" libelle="Justificatif" type="file" requis col="col-12" />
                                    </x-modale>
                                    <x-modale :modale-id="'annuler-realisation-'.$r->id" titre="Annuler la réalisation" icone="slash-circle" :action="route('realisations.annuler', $r)" bouton="Confirmer l'annulation" couleur="danger">
                                        <x-champ nom="motif" libelle="Motif" requis minlength="5" col="col-12" />
                                    </x-modale>
                                @endif
                            </div>
                        @endforeach
                        @if ($peutSaisir)
                            <x-bouton-modale :cible="'realisation-'.$i['indicateur']->id" icone="plus-lg" class="mt-2">Saisir une réalisation</x-bouton-modale>
                            <x-modale :modale-id="'realisation-'.$i['indicateur']->id" :titre="'Réalisation — '.$i['indicateur']->libelle" icone="graph-up-arrow" :action="route('realisations.store', $i['indicateur'])" bouton="Ajouter">
                                <x-champ nom="quantite" libelle="Quantité réalisée" type="montant" requis />
                                <x-champ nom="date_effective" libelle="Date effective" type="date" :valeur="today()" requis />
                                <x-champ nom="commentaire" libelle="Commentaire" />
                            </x-modale>
                        @endif
                    </div>
                @empty
                    <p class="text-muted small mb-0">Aucun résultat attendu : activité exclue du taux physique.</p>
                @endforelse
            </x-carte>
            @if ($peutSaisir)
                <x-modale :modale-id="'statut-activite-'.$noeud->id" :titre="'Statut d\'exécution — '.$noeud->code" icone="flag" :action="route('activites.statut', $noeud)">
                    <x-champ nom="statut_execution" libelle="Statut d'exécution" :options="\App\Models\ElementVersion::STATUTS_EXECUTION" :valeur="$noeud->statut_execution" :vide="false" col="col-12" />
                </x-modale>
            @endif
        @endforeach
    @endif
</x-layouts.app>
