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
    <x-modale modale-id="decision-organisation" titre="Suspendre ou refuser" icone="slash-circle" :action="route('plateforme.organisations.decision', $organisation->id)" bouton="Appliquer" couleur="danger">
        <x-champ nom="statut" libelle="Décision" :options="['suspendue' => 'Suspendre', 'refusee' => 'Refuser']" :vide="false" requis />
        <x-champ nom="motif" libelle="Motif" requis />
    </x-modale>
    <x-carte titre="Accès aux données">
        <p class="small text-muted">Le Super Administrateur n'a pas accès aux données des organisations. Seule une autorisation temporaire accordée par l'organisation ouvre un accès en lecture seule, journalisé.</p>
        @if ($acces)
            <p class="small">Autorisation jusqu'au {{ $acces->expire_le->format('d/m/Y H:i') }} — {{ $acces->motif }}</p>
            <form method="POST" action="{{ route('plateforme.assistance.entrer', $organisation->id) }}">@csrf<button class="btn btn-warning"><i aria-hidden="true" class="bi bi-eye"></i> Entrer en lecture seule</button></form>
        @else
            <p class="mb-0" data-testid="aucun-acces">Aucune autorisation en cours.</p>
        @endif
    </x-carte>
</x-layouts.app>
