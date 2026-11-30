<x-layouts.app titre="Mon profil">
    <div class="row">
        <div class="col-lg-6">
            <x-carte titre="Mot de passe">
                <p class="small text-muted">Choisissez au moins 10 caractères, avec majuscules, minuscules et chiffres.</p>
                <x-bouton-modale cible="mot-de-passe" icone="key">Modifier mon mot de passe</x-bouton-modale>
            </x-carte>
            <x-modale modale-id="mot-de-passe" titre="Modifier mon mot de passe" icone="key" :action="route('profil.mot-de-passe')" methode="PUT" bouton="Modifier">
                <x-champ nom="actuel" libelle="Mot de passe actuel" type="password" requis />
                <x-champ nom="password" libelle="Nouveau mot de passe" type="password" requis />
                <x-champ nom="password_confirmation" libelle="Confirmation" type="password" requis />
            </x-modale>
        </div>
        <div class="col-lg-6">
            <x-carte titre="Double authentification (recommandée)">
                @if (auth()->user()->totp_active_le)
                    <p><span class="badge text-bg-success">Activée</span> depuis le {{ auth()->user()->totp_active_le->format('d/m/Y') }}.</p>
                    <x-bouton-modale cible="totp-desactiver" icone="shield-x" classe="btn btn-sm btn-outline-danger">Désactiver</x-bouton-modale>
                    <x-modale modale-id="totp-desactiver" titre="Désactiver la double authentification" icone="shield-x" :action="route('profil.totp.desactiver')" methode="DELETE" bouton="Désactiver" couleur="danger">
                        <x-champ nom="actuel" libelle="Mot de passe actuel" type="password" requis col="col-12" />
                    </x-modale>
                @elseif ($secret)
                    <p class="small">Dans votre application d'authentification, ajoutez un compte avec cette clé (type « basé sur le temps ») :</p>
                    <p class="font-monospace fs-5 text-break" data-testid="totp-secret">{{ trim(chunk_split($secret, 4, ' ')) }}</p>
                    <p class="small text-break text-muted">otpauth://totp/PTBA:{{ rawurlencode(auth()->user()->email) }}?secret={{ $secret }}&amp;issuer=PTBA</p>
                    <x-bouton-modale cible="totp-activer" icone="shield-check">Saisir le code et activer</x-bouton-modale>
                    <x-modale modale-id="totp-activer" titre="Activer la double authentification" icone="shield-check" :action="route('profil.totp.activer')" methode="PUT" bouton="Activer">
                        <x-champ nom="code" libelle="Code affiché par l'application" requis inputmode="numeric" col="col-12" />
                    </x-modale>
                @else
                    <p class="small">Un code à usage unique sera demandé à chaque connexion.</p>
                    <form method="POST" action="{{ route('profil.totp.preparer') }}">@csrf<button class="btn btn-outline-primary btn-sm"><i aria-hidden="true" class="bi bi-gear"></i> Configurer</button></form>
                @endif
            </x-carte>
        </div>
    </div>
</x-layouts.app>
