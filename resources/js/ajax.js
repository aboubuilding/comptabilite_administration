import $ from 'jquery';

/*
 * Formulaires envoyés en AJAX (attribut data-ajax), avec jQuery servi en local.
 * - Jeton CSRF lu dans la balise <meta name="csrf-token">.
 * - Erreurs 422 affichées sous chaque champ ; message général en tête du formulaire.
 * - Bouton désactivé pendant l'envoi (la double soumission est aussi bloquée côté serveur).
 * - Réussite : le serveur renvoie { message, redirection } ; la page de destination affiche le message.
 * Aucun calcul n'est fait ici : le serveur reste la seule source des montants et des contrôles.
 */

/** « lignes.0.montant » → « lignes[0][montant] » */
function nomDuChamp(cle) {
    const [premier, ...reste] = cle.split('.');
    return premier + reste.map((p) => `[${p}]`).join('');
}

function nettoyer($form) {
    $form.find('.is-invalid').removeClass('is-invalid');
    $form.find('.invalid-feedback[data-ajax-erreur], .alert[data-ajax-erreur]').remove();
}

function liberer($form) {
    delete $form[0].dataset.envoye;
    $form.find('button').prop('disabled', false);
}

function alerte($form, message, details = []) {
    const $alerte = $('<div class="alert alert-danger small" role="alert" data-ajax-erreur></div>').text(message);
    if (details.length) {
        const $liste = $('<ul class="mb-0 mt-2"></ul>');
        details.forEach((d) => $liste.append($('<li></li>').text(d)));
        $alerte.append($liste);
    }
    const $cible = $form.find('.modal-body').first();
    ($cible.length ? $cible : $form).prepend($alerte);
}

function afficherErreurs($form, erreurs) {
    Object.entries(erreurs).forEach(([cle, messages]) => {
        const $champ = $form.find(`[name="${nomDuChamp(cle)}"], [name="${nomDuChamp(cle)}[]"]`).not('[type=hidden], :disabled').first();
        if (!$champ.length) return;
        $champ.addClass('is-invalid');
        const $erreur = $('<div class="invalid-feedback d-block" data-ajax-erreur></div>').text(messages[0]);
        const $conteneur = $champ.closest('.form-check');
        ($conteneur.length ? $conteneur : $champ).after($erreur);
    });
}

export function activerAjax() {
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
        },
    });

    // Enregistré après le gestionnaire général d'app.js : confirmation et anti double envoi passent d'abord.
    $(document).on('submit', 'form[data-ajax]', function (e) {
        if (e.isDefaultPrevented()) return; // confirmation refusée ou formulaire déjà envoyé
        e.preventDefault();
        const formulaire = this;
        const $form = $(this);
        nettoyer($form);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST', // _method porte PUT ou DELETE, comme pour un envoi classique
            data: new FormData(this),
            processData: false,
            contentType: false,
        })
            .done((r) => {
                window.location.assign(r.redirection || window.location.href);
            })
            .fail((xhr) => {
                const r = xhr.responseJSON || {};
                if (xhr.status === 422 && r.errors) {
                    afficherErreurs($form, r.errors);
                    alerte($form, 'Certains champs sont à corriger.');
                } else if (xhr.status === 422) {
                    alerte($form, r.message || 'Opération refusée.', r.details || []);
                } else if (xhr.status === 419) {
                    alerte($form, 'La session a expiré : rechargez la page.');
                } else if (xhr.status === 403) {
                    alerte($form, r.message || 'Vous n\'avez pas le droit de faire cette opération.');
                } else {
                    alerte($form, 'Erreur inattendue. Réessayez ou contactez l\'administrateur.');
                }
                liberer($form);
                // Un assistant en étapes affiche alors l'étape à corriger.
                formulaire.dispatchEvent(new CustomEvent('ajax:erreurs'));
            });
    });
}
