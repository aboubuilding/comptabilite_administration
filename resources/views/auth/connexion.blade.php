<x-layouts.public titre="Connexion">
    <div class="page-centree"><div class="carte" style="max-width:420px;width:100%"><div class="carte-corps p-4">
        <h1 class="h4"><i aria-hidden="true" class="bi bi-bank2"></i> Connexion</h1>
        <x-messages />
        <form method="POST" action="{{ route('connexion') }}" class="row g-3">
            @csrf
            <x-champ nom="email" libelle="Courriel" type="email" requis col="col-12" autocomplete="username" autofocus />
            <x-champ nom="password" libelle="Mot de passe" type="password" requis col="col-12" autocomplete="current-password" />
            <div class="col-12"><button class="btn btn-primary w-100"><i aria-hidden="true" class="bi bi-box-arrow-in-right"></i> Se connecter</button></div>
        </form>
        <p class="small mt-3 mb-0"><a href="{{ route('accueil') }}">Accueil</a> · <a href="{{ route('inscription') }}">Créer une organisation</a></p>
    </div></div></div>
</x-layouts.public>
