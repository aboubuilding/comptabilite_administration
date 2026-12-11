// Saisie en devise : taux prérempli par la parité, contre-valeur affichée à titre indicatif.
// Calcul en entiers (BigInt), comme le serveur : montant × taux arrondi au centime, demi supérieur.
// Le serveur recalcule et seul son résultat est enregistré.

const fcfa = new Intl.NumberFormat('fr-FR');

/** « 1 234,5 » → 123450n pour 2 décimales ; null si la saisie n'est pas un nombre positif. */
export function enEntier(saisie, decimales) {
    const s = (saisie || '').replace(/[\s  ]/g, '').replace(',', '.');
    if (!new RegExp(`^\\d{1,16}(\\.\\d{0,${decimales}})?$`).test(s)) return null;
    const [entier, fraction = ''] = s.split('.');
    return BigInt(entier + fraction.padEnd(decimales, '0'));
}

/** Centimes (BigInt) → « 1 234,50 FCFA ». */
export function enFcfa(centimes) {
    const reste = centimes % 100n;
    return `${fcfa.format(centimes / 100n)}${reste ? ',' + String(reste).padStart(2, '0') : ''} FCFA`;
}

function contreValeur(form) {
    const sortie = form.querySelector('[data-contre-valeur] output');
    if (!sortie) return;
    const montant = enEntier(form.querySelector('[data-montant]')?.value, 2);
    const taux = enEntier(form.querySelector('[data-taux]')?.value, 6);
    if (montant === null || taux === null) {
        sortie.textContent = '—';
        return;
    }
    sortie.textContent = enFcfa((montant * taux + 500000n) / 1000000n);
}

function majDevise(select) {
    const form = select.closest('form');
    const taux = form.querySelector('[data-taux]');
    if (!taux) return;
    const reference = select.value === select.dataset.reference;
    taux.closest('[class*="col-"]').classList.toggle('d-none', reference);
    form.querySelector('[data-contre-valeur]')?.classList.toggle('d-none', reference);
    // Le taux suit la parité tant que l'utilisateur ne l'a pas modifié.
    if (!reference && (taux.value === '' || taux.dataset.auto === '1')) {
        taux.value = JSON.parse(select.dataset.parites || '{}')[select.value] || '';
        taux.dataset.auto = '1';
    }
    contreValeur(form);
}

export function activerDevises() {
    document.querySelectorAll('select[data-devise]').forEach(majDevise);
    document.addEventListener('change', (e) => {
        if (e.target.matches('select[data-devise]')) majDevise(e.target);
    });
    document.addEventListener('input', (e) => {
        if (e.target.matches('[data-taux]')) e.target.dataset.auto = '0';
        if (e.target.matches('[data-taux], [data-montant]')) contreValeur(e.target.form);
    });
}
