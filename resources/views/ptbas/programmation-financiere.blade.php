@use('App\Support\Argent')
<x-layouts.app :titre="'Programmation financière de l\'activité '.$noeud->code" :fil="['PTBA' => route('ptbas.index'), $ptba->code => route('ptbas.show', $ptba), $noeud->code => route('ptbas.elements.show', [$ptba, $noeud->ptba_element_id])]">
    <div class="alert alert-light border small">
        <i aria-hidden="true" class="bi bi-info-circle"></i> {{ $noeud->libelle }}. Montants que vous prévoyez de décaisser chaque mois : la programmation est
        indicative et se compare aux décaissements. Sa somme ne peut pas dépasser le budget de l'activité, <strong>@montant($budget)</strong>
        (programmé actuellement : <strong>@montant(Argent::somme($mois->all()))</strong>).
    </div>
    <form method="POST" action="{{ route('ptbas.activites.programmation.update', [$ptba, $noeud->ptba_element_id]) }}" class="row g-3" data-ajax>
        @csrf @method('PUT')
        @foreach (['Premier semestre' => range(1, 6), 'Second semestre' => range(7, 12)] as $titre => $plage)
            <x-groupe :titre="$titre" icone="calendar3">
                @foreach ($plage as $m)
                    <x-champ :nom="'mois['.$m.']'" :libelle="\App\Support\Mois::NOMS[$m].' (FCFA)'" type="montant" :valeur="$mois[$m] ?? null" />
                @endforeach
            </x-groupe>
        @endforeach
        <div class="col-12 d-flex gap-2">
            <button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer la programmation</button>
            <a class="btn btn-outline-secondary" href="{{ route('ptbas.elements.show', [$ptba, $noeud->ptba_element_id]) }}"><i aria-hidden="true" class="bi bi-x-circle"></i> Annuler</a>
        </div>
    </form>
</x-layouts.app>
