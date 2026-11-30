<table class="table table-sm align-middle" data-testid="livrables"><thead><tr><th>Livrable</th><th>Prévu / remis</th><th>Statut</th><th></th></tr></thead><tbody>
@forelse ($livrables as $l)
    @php
        $modifiable = ! \App\Support\Tenancy\Tenant::lectureSeule();
        $aRemettre = $modifiable && auth()->user()->peut('marches.gerer');
    @endphp
    <tr><td>{{ $l->intitule }} @if ($l->enRetard())<span class="badge text-bg-danger">En retard</span>@endif
            @if ($avecMarche)<div class="small"><a href="{{ route('marches.show', $l->marche) }}">{{ $l->marche->reference }}</a> · {{ $l->marche->fournisseur->raison_sociale }}</div>@endif
            @foreach ($l->pieces()->get() as $p)<a class="small d-block" href="{{ route('pieces.show', $p) }}"><i aria-hidden="true" class="bi bi-paperclip"></i> {{ $p->nom_original }}</a>@endforeach</td>
        <td class="small">@date($l->date_prevue)<div class="text-muted">{{ $l->date_remise ? 'remis le '.$l->date_remise->format('d/m/Y') : 'non remis' }}</div></td>
        <td><x-statut :statut="$l->statut" :libelles="\App\Models\Livrable::STATUTS" /></td>
        <td class="text-end text-nowrap">
            @if ($aRemettre)
                <x-bouton-modale :cible="'piece-livrable-'.$l->id" icone="paperclip" classe="btn btn-sm btn-outline-secondary">Joindre</x-bouton-modale>
                <x-bouton-modale :cible="'remise-livrable-'.$l->id" icone="box-arrow-in-down" classe="btn btn-sm btn-outline-primary">{{ $l->statut === 'remis' ? 'Corriger la remise' : 'Enregistrer la remise' }}</x-bouton-modale>
                <x-modale :modale-id="'piece-livrable-'.$l->id" titre="Joindre le fichier du livrable" icone="paperclip" :action="route('pieces.store', ['Livrable', $l->id])" fichiers :caches="['categorie' => 'justificatif']" bouton="Joindre" icone-bouton="upload">
                    <x-champ nom="fichier" libelle="Fichier" type="file" requis col="col-12" />
                </x-modale>
                <x-modale :modale-id="'remise-livrable-'.$l->id" titre="Remise du livrable" icone="box-arrow-in-down" :action="route('livrables.action', $l)" >
                    <x-champ nom="date_remise" libelle="Date de remise" type="date" :valeur="$l->date_remise ?? today()" requis />
                </x-modale>
            @endif
        </td></tr>
@empty
    <tr><td colspan="4" class="text-muted">Aucun livrable.</td></tr>
@endforelse
</tbody></table>
