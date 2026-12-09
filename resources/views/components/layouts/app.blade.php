@props(['titre', 'fil' => []])
@php
    $utilisateur = auth()->user();
    $tenant = \App\Support\Tenancy\Tenant::id();
    $organisation = $tenant ? \App\Models\Organisation::find($tenant) : null;
    $exercices = $tenant ? \App\Models\Exercice::orderByDesc('annee')->get() : collect();
    $exerciceActif = $tenant ? \App\Http\Controllers\Controller::exerciceActif() : null;
    // Icône de chaque rubrique du menu horizontal.
    $iconesGroupes = ['PTBA' => 'journal-richtext', 'Financements' => 'cash-stack', 'Marchés et tiers' => 'briefcase', 'Exécution' => 'arrow-right-circle',
        'Dépenses hors PTBA' => 'bag', 'Reporting' => 'graph-up', 'Audit' => 'shield-check', 'Administration' => 'gear', 'Plateforme' => 'buildings'];
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $titre }} — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="app">
    <header class="entete">
        <a class="marque" href="{{ $tenant ? route('tableau-de-bord') : route('plateforme.organisations.index') }}"><i aria-hidden="true" class="bi bi-bank2"></i> PTBA &amp; Budget</a>
        <div class="organisation me-auto">
            @if ($organisation?->logo)<img class="logo" src="{{ route('admin.organisation.logo') }}" alt="Logo">@endif
            <div>
                <div class="fw-bold" data-testid="organisation-active">{{ $organisation?->nom ?? 'Administration de la plateforme' }}</div>
                <div class="small">{{ $organisation?->sigle }}</div>
            </div>
        </div>
        @if ($exercices->isNotEmpty())
            <form method="GET" action="{{ route('tableau-de-bord') }}" class="d-flex align-items-center gap-1">
                <label for="exercice-actif" class="small">Exercice</label>
                <select id="exercice-actif" name="exercice_actif" class="form-select form-select-sm w-auto" data-auto-submit>
                    @foreach ($exercices as $e)<option value="{{ $e->id }}" @selected($exerciceActif?->id === $e->id)>{{ $e->annee }}</option>@endforeach
                </select>
            </form>
        @endif
        @if ($tenant)
            @php $nonLues = $utilisateur->unreadNotifications()->count(); @endphp
            <a href="{{ route('notifications.index') }}" class="btn btn-sm btn-outline-light position-relative" aria-label="Notifications{{ $nonLues ? ' ('.$nonLues.' non lues)' : '' }}" data-testid="cloche"><i aria-hidden="true" class="bi bi-bell"></i>@if ($nonLues)<span class="badge text-bg-warning ms-1" data-testid="non-lues">{{ $nonLues }}</span>@endif</a>
        @endif
        <a href="{{ route('profil') }}" class="btn btn-sm btn-outline-light"><i aria-hidden="true" class="bi bi-person-circle"></i> {{ $utilisateur->name }}</a>
        <form method="POST" action="{{ route('deconnexion') }}">@csrf<button class="btn btn-sm btn-outline-light" aria-label="Se déconnecter" title="Se déconnecter"><i aria-hidden="true" class="bi bi-box-arrow-right"></i></button></form>
        <button type="button" class="btn btn-sm btn-outline-light menu-bascule" data-menu aria-label="Ouvrir le menu"><i aria-hidden="true" class="bi bi-list"></i></button>
    </header>
    <nav class="menu" aria-label="Menu principal">
        @foreach (\App\Support\Menu::pour($utilisateur) as $groupe => $liens)
            @if ($groupe === '')
                @foreach ($liens as $l)
                    <a class="menu-lien {{ $l['actif'] ? 'actif' : '' }}" href="{{ $l['url'] }}"><i aria-hidden="true" class="bi bi-{{ $l['icone'] }}"></i> {{ $l['libelle'] }}</a>
                @endforeach
            @else
                <div class="dropdown">
                    <button type="button" class="menu-lien dropdown-toggle {{ collect($liens)->contains('actif', true) ? 'actif' : '' }}" data-bs-toggle="dropdown" aria-expanded="false">
                        <i aria-hidden="true" class="bi bi-{{ $iconesGroupes[$groupe] ?? 'folder' }}"></i> {{ $groupe }}</button>
                    <ul class="dropdown-menu">
                        @foreach ($liens as $l)
                            <li><a class="dropdown-item {{ $l['actif'] ? 'active' : '' }}" href="{{ $l['url'] }}"><i aria-hidden="true" class="bi bi-{{ $l['icone'] }}"></i> {{ $l['libelle'] }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endforeach
    </nav>
    <main class="contenu">
        @if ($utilisateur->est_super_admin && $organisation)
            <div class="alert alert-warning d-flex justify-content-between align-items-center gap-2" data-testid="bandeau-administrateur-general">
                <span><i aria-hidden="true" class="bi bi-person-gear"></i> Vous agissez dans <strong>{{ $organisation->nom }}</strong> en tant qu'administrateur général. Toutes vos actions sont journalisées.</span>
                <form method="POST" action="{{ route('plateforme.organisations.quitter') }}">@csrf @method('DELETE')<button class="btn btn-sm btn-warning"><i aria-hidden="true" class="bi bi-box-arrow-left"></i> Quitter l'organisation</button></form>
            </div>
        @endif
        @if ($fil)
            <nav aria-label="Fil d'Ariane"><ol class="breadcrumb small mb-1">
                @foreach ($fil as $libelle => $url)<li class="breadcrumb-item">@if ($url)<a href="{{ $url }}">{{ $libelle }}</a>@else{{ $libelle }}@endif</li>@endforeach
            </ol></nav>
        @endif
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h1 class="h4 mb-0">{{ $titre }}</h1>
            <div class="d-flex gap-2 flex-wrap no-print">{{ $actions ?? '' }}</div>
        </div>
        <x-messages />
        {{ $slot }}
    </main>
</div>
@stack('modales')
</body>
</html>
