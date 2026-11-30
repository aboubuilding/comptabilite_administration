<x-layouts.public titre="Vérification">
    <div class="page-centree"><div class="carte" style="max-width:420px;width:100%"><div class="carte-corps p-4">
        <h1 class="h4">Double authentification</h1>
        <x-messages />
        <form method="POST" action="{{ route('connexion.code') }}" class="row g-3">
            @csrf
            <x-champ nom="code" libelle="Code à 6 chiffres de votre application" requis col="col-12" inputmode="numeric" autocomplete="one-time-code" autofocus />
            <div class="col-12"><button class="btn btn-primary w-100"><i aria-hidden="true" class="bi bi-shield-check"></i> Vérifier</button></div>
        </form>
    </div></div></div>
</x-layouts.public>
