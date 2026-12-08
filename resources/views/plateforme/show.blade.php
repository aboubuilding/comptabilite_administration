<x-layouts.app :titre="$organisation->nom" :fil="['Organisations' => route('plateforme.organisations.index'), $organisation->sigle => null]">
    <x-carte titre="Demande">
        <dl class="fiche">
            <dt>Statut</dt><dd><x-statut :statut="$organisation->statut" :libelles="\App\Models\Organisation::STATUTS" /></dd>
            <dt>Administrateur principal</dt><dd>{{ $organisation->adminPrincipal?->name }} — {{ $organisation->adminPrincipal?->email }}</dd>
            <dt>Coordonnées</dt><dd>{{ implode(' · ', array_filter([$organisation->adresse, $organisation->telephone, $organisation->email])) ?: '—' }}</dd>
            <dt>Message</dt><dd>{{ $organisation->message_demande ?: '—' }}</dd>
            <dt>Motif de la dernière décision</dt><dd>{{ $organisation->motif_decision ?: '—' }}</dd>
        </dl>
    </x-carte>
    <x-carte titre="Décision">
        @if ($organisation->statut !== 'active')
            <form method="POST" action="{{ route('plateforme.organisations.approuver', $organisation->id) }}" class="mb-3" data-confirm="Activer cette organisation ?">@csrf<button class="btn btn-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Approuver et activer</button></form>
        @endif
        <x-bouton-modale cible="decision-organisation" icone="slash-circle" classe="btn btn-outline-danger">Suspendre ou refuser</x-bouton-modale>
    </x-carte>
    <x-modale modale-id="decision-organisation" titre="Suspendre ou refuser" icone="slash-circle" :action="route('plateforme.organisations.decision', $organisation->id)" bouton="Appliquer" couleur="danger" ajax>
        <x-champ nom="statut" libelle="Décision" :options="['suspendue' => 'Suspendre', 'refusee' => 'Refuser']" :vide="false" requis />
        <x-champ nom="motif" libelle="Motif" requis />
    </x-modale>
    <x-carte titre="Agir dans l'organisation">
        <p class="small text-muted">L'administrateur général peut consulter et modifier toutes les données de l'organisation. Chacune de ses actions est inscrite au journal avec la mention « administrateur général ».</p>
        @can('entrer', $organisation)
            <form method="POST" action="{{ route('plateforme.organisations.entrer', $organisation->id) }}">@csrf<button class="btn btn-primary" data-testid="entrer-organisation"><i aria-hidden="true" class="bi bi-box-arrow-in-right"></i> Entrer dans l'organisation</button></form>
        @else
            <p class="mb-0" data-testid="entree-impossible">Possible seulement pour une organisation active ou suspendue.</p>
        @endcan
    </x-carte>
</x-layouts.app>
