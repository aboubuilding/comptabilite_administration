// Assistant de saisie d'une dépense du PTBA, étape par étape (formulaire[data-assistant]).
// Les totaux et le contrôle du disponible affichés ici sont indicatifs : le serveur recalcule et décide.
import $ from 'jquery';
import { enEntier, enFcfa } from './devises';

export function activerAssistant() {
    const form = document.querySelector('form[data-assistant]');
    if (!form) return;

    const q = (selecteur) => form.querySelector(selecteur);
    const sections = [...form.querySelectorAll('[data-etape]')];
    const derniere = sections.length - 1;
    const message = q('[data-message-etape]');
    let courante = 0;
    let atteinte = 0;

    const dire = (texte) => {
        message.textContent = texte;
        message.hidden = !texte;
    };

    // ---- Montants par source

    const ligne = () => q('input[name="ligne_budgetaire_id"]:checked');
    const parts = () => [...form.querySelectorAll('[data-part]:not(:disabled)')];

    function taux() {
        const devise = q('select[data-devise]');
        return devise.value === devise.dataset.reference ? 1000000n : enEntier(q('[data-taux]').value, 6);
    }

    /** Contre-valeurs en centimes ; signale les montants illisibles et les dépassements. */
    function calculer() {
        let total = 0n;
        let erreur = '';
        const cours = taux();
        const lignes = [];
        parts().forEach((champ) => {
            const saisie = champ.value.trim();
            const montant = saisie === '' ? 0n : enEntier(saisie, 2);
            const alerte = champ.parentElement.querySelector('[data-depassement]');
            let depasse = false;
            if (montant === null) {
                erreur = `Montant illisible pour la source ${champ.dataset.source}.`;
            } else if (montant > 0n && cours !== null) {
                const xof = (montant * cours + 500000n) / 1000000n;
                total += xof;
                depasse = xof > (enEntier(champ.dataset.disponible, 2) ?? 0n);
                if (depasse) erreur = `Le montant pris sur ${champ.dataset.source} dépasse son disponible.`;
                lignes.push([champ.dataset.source, enFcfa(xof)]);
            }
            champ.classList.toggle('is-invalid', depasse || montant === null);
            alerte.hidden = !depasse;
        });
        q('[data-total]').textContent = enFcfa(total);

        return { total, erreur: cours === null ? 'Indiquez le taux de change.' : erreur, lignes };
    }

    /** N'active que le tableau de l'activité cochée, et ne propose que ses TDR et marchés. */
    function choisirLigne() {
        const choix = ligne();
        form.querySelectorAll('[data-ventilation]').forEach((bloc) => {
            const actif = !!choix && bloc.dataset.ventilation === choix.value;
            bloc.hidden = !actif;
            bloc.querySelectorAll('input').forEach((i) => (i.disabled = !actif));
        });
        ['tdr_id', 'marche_id'].forEach((nom) => {
            const liste = q(`select[name="${nom}"]`);
            [...liste.options].forEach((o) => {
                if (!o.value) return;
                // Un marché sans activité reste proposé ; un TDR relève toujours d'une activité.
                const autre = !!choix && o.dataset.activite !== '' && o.dataset.activite !== choix.dataset.activite;
                o.hidden = o.disabled = autre;
                if (autre && o.selected) liste.value = '';
            });
        });
        calculer();
    }

    // ---- Étapes

    function controler(i) {
        dire('');
        if (i === 0) {
            if (!ligne()) return dire('Choisissez le PTBA puis une activité.'), false;
            const { total, erreur } = calculer();
            if (erreur) return dire(erreur), false;
            if (total === 0n) return dire('Saisissez le montant pris sur au moins une source de financement.'), false;
        }
        const invalide = [...sections[i].querySelectorAll('input, select, textarea')].find((c) => !c.disabled && !c.checkValidity());
        if (invalide) {
            invalide.reportValidity();
            return false;
        }
        return true;
    }

    function montrer(i) {
        courante = i;
        atteinte = Math.max(atteinte, i);
        sections.forEach((s, n) => (s.hidden = n !== i));
        form.querySelectorAll('[data-aller]').forEach((b) => {
            const n = Number(b.dataset.aller);
            b.classList.toggle('active', n === i);
            b.disabled = n > atteinte;
        });
        q('[data-precedent]').hidden = i === 0;
        q('[data-suivant]').hidden = i === derniere;
        q('[data-enregistrer]').hidden = i !== derniere;
        if (i === derniere) recapituler();
    }

    /** Étapes franchies une à une : aucune n'est sautée sans contrôle. */
    function aller(cible) {
        for (let i = courante; i < cible; i++) {
            if (!controler(i)) {
                montrer(i);
                return;
            }
        }
        dire('');
        montrer(cible);
    }

    function recapituler() {
        const texte = (nom) => {
            const champ = q(`[name="${nom}"]`);
            if (!champ) return '';
            if (champ.tagName === 'SELECT') return champ.value ? champ.options[champ.selectedIndex].text : '';
            if (champ.type === 'file') return champ.files[0]?.name ?? '';
            return champ.value.trim();
        };
        const { total, lignes } = calculer();
        const infos = [
            ['PTBA', texte('ptba')],
            ['Activité', ligne()?.dataset.libelle ?? ''],
            ...lignes.map(([source, montant]) => [`Pris sur ${source}`, montant]),
            ['Montant total', enFcfa(total)],
            ['Objet', texte('objet')],
            ['Bénéficiaire', texte('fournisseur_id') || texte('beneficiaire_id') || texte('beneficiaire') || 'Non précisé'],
            ['TDR', texte('tdr_id')],
            ['Marché', texte('marche_id')],
            ['Date', texte('date_evenement').split('-').reverse().join('/')],
            ...[...form.querySelectorAll('input[type=file]')].filter((f) => f.files.length)
                .map((f) => [f.labels[0].textContent.replace('*', '').trim(), f.files[0].name]),
        ];
        const liste = document.createElement('dl');
        liste.className = 'fiche mb-0';
        infos.filter(([, valeur]) => valeur).forEach(([titre, valeur]) => {
            const dt = document.createElement('dt');
            const dd = document.createElement('dd');
            dt.textContent = titre;
            dd.textContent = valeur;
            liste.append(dt, dd);
        });
        q('[data-recapitulatif]').replaceChildren(liste);
    }

    // ---- Événements

    q('[data-suivant]').addEventListener('click', () => aller(courante + 1));
    q('[data-precedent]').addEventListener('click', () => aller(courante - 1));
    q('[data-etapes]').addEventListener('click', (e) => {
        const bouton = e.target.closest('[data-aller]');
        if (bouton) aller(Number(bouton.dataset.aller));
    });
    // La touche Entrée passe à l'étape suivante au lieu d'enregistrer.
    form.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && e.target.tagName !== 'BUTTON' && courante !== derniere) {
            e.preventDefault();
            aller(courante + 1);
        }
    });
    form.addEventListener('input', (e) => {
        if (e.target.matches('[data-part], [data-taux]')) {
            dire('');
            calculer();
        }
    });
    form.addEventListener('change', (e) => {
        if (e.target.name === 'ligne_budgetaire_id') choisirLigne();
        if (e.target.matches('select[data-devise]')) calculer();
        if (e.target.name === 'marche_id') {
            // Le fournisseur d'un marché est son titulaire.
            const titulaire = e.target.options[e.target.selectedIndex].dataset.fournisseur;
            if (titulaire) q('select[name="fournisseur_id"]').value = titulaire;
        }
        if (e.target.matches('[data-ptba]')) charger(e.target);
    });

    function charger(liste) {
        const zone = q('[data-imputation]');
        if (!liste.value) {
            zone.replaceChildren();
            calculer();
            return;
        }
        zone.textContent = 'Chargement des activités…';
        $.ajax({ url: liste.dataset.url.replace('__PTBA__', liste.value), dataType: 'html', headers: { Accept: 'text/html' } })
            .done((html) => {
                zone.innerHTML = html;
                atteinte = 0;
                choisirLigne();
                montrer(0);
            })
            .fail(() => {
                zone.textContent = '';
                dire('Les activités n\'ont pas pu être chargées.');
            });
    }

    // Erreurs du serveur : on revient à la première étape qui en porte.
    form.addEventListener('ajax:erreurs', () => {
        const n = sections.findIndex((s) => s.querySelector('.is-invalid'));
        if (n >= 0) montrer(n);
        form.scrollIntoView({ block: 'start' });
    });

    choisirLigne();
    montrer(0);
}
