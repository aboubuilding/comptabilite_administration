<x-layouts.public titre="Accueil">
    <header class="hero">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center mb-5">
                <span class="titre text-white fs-5"><i aria-hidden="true" class="bi bi-bank2"></i> PTBA &amp; Budget</span>
                <a class="btn btn-outline-light btn-sm" href="{{ route('connexion') }}"><i aria-hidden="true" class="bi bi-box-arrow-in-right"></i> Connexion</a>
            </div>
            <div class="row align-items-center g-4">
                <div class="col-lg-7">
                    <h1>Pilotez vos budgets, maîtrisez vos dépenses, mesurez vos performances</h1>
                    <p class="lead mt-3">La plateforme de gestion des Plans de Travail et Budgets Annuels (PTBA) et de suivi de la dépense publique, pour les ministères, institutions et organismes publics.</p>
                    <div class="d-flex gap-2 flex-wrap mt-4">
                        <a class="btn btn-light btn-lg" href="{{ route('connexion') }}"><i aria-hidden="true" class="bi bi-box-arrow-in-right"></i> Connexion</a>
                        <a class="btn btn-outline-light btn-lg" href="{{ route('inscription') }}"><i aria-hidden="true" class="bi bi-building-add"></i> Créer une organisation</a>
                        <a class="btn btn-link link-light btn-lg" href="{{ route('inscription', ['type' => 'demonstration']) }}"><i aria-hidden="true" class="bi bi-play-circle"></i> Demander une démonstration</a>
                    </div>
                </div>
                <div class="col-lg-5 d-none d-lg-block">
                    {{-- Illustration : la chaîne de la dépense --}}
                    <svg viewBox="0 0 420 300" role="img" aria-label="Chaîne de la dépense : engagement, ordonnancement, décaissement" class="w-100">
                        @foreach (['Engagement' => 20, 'Ordonnancement' => 115, 'Décaissement' => 210] as $libelle => $y)
                            <rect x="{{ 20 + $loop->index * 70 }}" y="{{ $y }}" width="240" height="66" rx="12" fill="#fff" opacity="{{ 0.96 - $loop->index * 0.06 }}"/>
                            <circle cx="{{ 55 + $loop->index * 70 }}" cy="{{ $y + 33 }}" r="17" fill="#155c3d"/>
                            <text x="{{ 55 + $loop->index * 70 }}" y="{{ $y + 39 }}" text-anchor="middle" fill="#fff" font-size="17" font-weight="700">{{ $loop->iteration }}</text>
                            <text x="{{ 84 + $loop->index * 70 }}" y="{{ $y + 39 }}" fill="#0b2e20" font-size="18" font-weight="700">{{ $libelle }}</text>
                        @endforeach
                    </svg>
                </div>
            </div>
        </div>
    </header>

    <section class="section"><div class="container">
        <h2 class="h3">La solution</h2>
        <p class="col-lg-9">Un système de pilotage administratif, financier et opérationnel : de l'élaboration du PTBA à son évaluation, chaque franc engagé reste rattaché à ses crédits, à sa source de financement et à ses justificatifs. Chaque organisation travaille dans un espace strictement cloisonné.</p>
        <h3 class="h5 mt-4">Les modules</h3>
        <div class="row g-3">
            @foreach ([['journal-richtext', 'PTBA', 'Composantes, activités, budgets, résultats attendus ; budget initial figé et comparé au budget actualisé.'], ['bar-chart-steps', 'Suivi des PTBA', 'Prévu et réalisé, taux d\'exécution physique pondéré, activités en retard.'], ['bank', 'Bailleurs et financements', 'État, bailleurs et partenaires, financements prévus et fonds mobilisés.'], ['file-earmark-text', 'Marchés et fournisseurs', 'Marchés, avenants, livrables, factures et historique des paiements.'], ['bag', 'Dépenses hors PTBA', 'Lignes et crédits hors PTBA, suivis et filtrés séparément des plans de travail.'], ['graph-up', 'Reporting et transparence', 'Tableaux de bord, états Excel et PDF, journal d\'audit en ajout seul.']] as [$icone, $titre, $texte])
                <div class="col-md-6 col-lg-4"><div class="carte h-100"><div class="carte-corps"><div class="pastille mb-2"><i aria-hidden="true" class="bi bi-{{ $icone }}"></i></div><h4 class="h6">{{ $titre }}</h4><p class="mb-0 small">{{ $texte }}</p></div></div></div>
            @endforeach
        </div>
    </div></section>

    <section class="section"><div class="container">
        <h2 class="h3">Une chaîne de la dépense paramétrable</h2>
        <div class="row g-3 mt-1">
            @foreach ([['Un circuit par organisation', 'Phases ordonnées, versionnées, avec validation et pièces exigées au choix pour chaque phase.'], ['Des phases bornées', 'Une phase ne dépasse jamais ce qui est validé dans la précédente ; corrections datées et motivées.'], ['Décaissement', 'Seul le décaissement consomme les crédits. Référence de transaction unique : le double paiement est bloqué.']] as [$t, $x])
                <div class="col-md-4"><div class="carte h-100"><div class="carte-corps"><span class="badge text-bg-primary mb-2">Étape {{ $loop->iteration }}</span><h3 class="h5">{{ $t }}</h3><p class="mb-0">{{ $x }}</p></div></div></div>
            @endforeach
        </div>
    </div></section>

    <section class="section"><div class="container">
        <h2 class="h3">Les avantages pour votre administration</h2>
        <ul class="row list-unstyled mt-3">
            @foreach (['Des montants calculés en décimal exact, jamais saisis deux fois', 'Un PTBA en composantes et activités, avec des budgets plafonnés par composante', 'Trois profils simples : administrateur, directeur, comptable', 'La traçabilité de chaque saisie, de sa correction à son annulation', 'Des états prêts à transmettre, en Excel et en PDF', 'Une installation et des données hébergées chez vous'] as $a)
                <li class="col-md-6 mb-2"><i aria-hidden="true" class="bi bi-check-circle-fill text-primary"></i> {{ $a }}</li>
            @endforeach
        </ul>
    </div></section>

    @if ($organisations->isNotEmpty())
        <section class="section"><div class="container">
            <h2 class="h3">Organisations utilisatrices</h2>
            <div class="d-flex flex-wrap gap-2 mt-3">@foreach ($organisations as $o)<span class="badge text-bg-light border fs-6">{{ $o->nom }}</span>@endforeach</div>
        </div></section>
    @endif

    <footer class="hero py-4"><div class="container d-flex justify-content-between flex-wrap gap-2">
        <span>PTBA &amp; Budget</span>
        <span><a class="link-light me-3" href="{{ route('connexion') }}">Se connecter</a><a class="link-light" href="{{ route('inscription') }}">Inscrire mon organisation</a></span>
    </div></footer>
</x-layouts.public>
