import { Modal } from 'bootstrap';
import Chart from 'chart.js/auto';
import { activerAjax } from './ajax';
import { activerDevises } from './devises';
import { activerAssistant } from './assistant';
import { activerOrganigrammes } from './organigramme';

// Aucun script en ligne (politique de sécurité) : tout passe par des attributs data-*.

document.addEventListener('submit', (e) => {
    const form = e.target;
    const question = e.submitter?.dataset.confirm || form.dataset.confirm;
    if (question && !window.confirm(question)) {
        e.preventDefault();
        return;
    }
    if (form.method.toLowerCase() !== 'post') return;
    // Protection contre la double soumission (le serveur reste le garant : verrous et jeton).
    if (form.dataset.envoye) {
        e.preventDefault();
        return;
    }
    form.dataset.envoye = '1';
    setTimeout(() => form.querySelectorAll('button[type=submit], button:not([type])').forEach((b) => (b.disabled = true)), 0);
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-envoye]').forEach((f) => {
        delete f.dataset.envoye;
        f.querySelectorAll('button').forEach((b) => (b.disabled = false));
    });
});

// Après une erreur de saisie, la fenêtre concernée se rouvre.
document.querySelectorAll('.modal[data-rouvrir]').forEach((m) => Modal.getOrCreateInstance(m).show());

// Le curseur se place dans le premier champ de la fenêtre qui s'ouvre.
document.addEventListener('shown.bs.modal', (e) => e.target.querySelector('.modal-body input:not([type=hidden]), .modal-body select, .modal-body textarea')?.focus());

document.addEventListener('change', (e) => {
    if (e.target.matches('[data-auto-submit]')) e.target.form.requestSubmit();
});

document.addEventListener('click', (e) => {
    const bascule = e.target.closest('[data-menu]');
    const menu = document.querySelector('.menu');
    if (bascule) menu?.classList.toggle('ouvert');
    else if (menu?.classList.contains('ouvert') && !e.target.closest('.menu')) menu.classList.remove('ouvert');

    // « Tout déplier » / « Tout replier » sur l'arbre d'un PTBA.
    const deplier = e.target.closest('[data-deplier]');
    if (deplier) {
        const ouvrir = deplier.dataset.deplier === '1';
        document.querySelectorAll('.bascule-niveau').forEach((b) => {
            if (b.classList.contains('collapsed') === ouvrir) b.click();
        });
    }

    const remplir = e.target.closest('[data-remplir]');
    if (remplir) document.querySelector(remplir.dataset.cible).value = remplir.dataset.remplir;
});

const vert = ['#155c3d', '#b7892f', '#5aa882', '#2f6f8f', '#9c5b3b', '#8aa39a', '#0b2e20', '#d6c08a'];
const nombre = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });

document.querySelectorAll('canvas[data-graphique]').forEach((canvas) => {
    const g = JSON.parse(canvas.dataset.graphique);
    const circulaire = g.type === 'doughnut';
    new Chart(canvas, {
        type: g.type,
        data: {
            labels: g.labels,
            datasets: g.series.map((s, i) => ({
                label: s.nom,
                data: s.valeurs.map(Number), // affichage uniquement : aucun calcul côté navigateur
                backgroundColor: circulaire ? vert : vert[i % vert.length],
                borderColor: circulaire ? '#fff' : vert[i % vert.length],
                borderWidth: 2,
            })),
        },
        options: {
            maintainAspectRatio: false,
            // Graphique cliquable : un segment ouvre la situation filtrée sur ce segment.
            onClick: (evenement, elements) => {
                if (!elements.length) return;
                const { datasetIndex, index } = elements[0];
                const lien = (g.liensSeries && g.liensSeries[datasetIndex]) || (g.liens && g.liens[index]);
                if (lien) window.location.href = lien;
            },
            onHover: (evenement, elements) => {
                const lien = elements.length && ((g.liensSeries && g.liensSeries[elements[0].datasetIndex]) || (g.liens && g.liens[elements[0].index]));
                evenement.native.target.style.cursor = lien ? 'pointer' : 'default';
            },
            indexAxis: g.horizontal ? 'y' : 'x',
            plugins: {
                legend: { position: 'bottom' },
                tooltip: { callbacks: { label: (c) => `${c.dataset.label || c.label} : ${nombre.format(circulaire ? c.parsed : (g.horizontal ? c.parsed.x : c.parsed.y))}${g.unite || ''}` } },
            },
            scales: circulaire ? {} : { [g.horizontal ? 'x' : 'y']: { beginAtZero: true, ticks: { callback: (v) => nombre.format(v) } } },
        },
    });
});

// Traitement par lot : le bouton cliqué fixe l'action, la case d'en-tête coche ou décoche toutes les lignes.
document.addEventListener('click', (e) => {
    const bouton = e.target.closest('[data-action-lot]');
    if (bouton) bouton.form.querySelector('input[name=action]').value = bouton.dataset.actionLot;
});
document.addEventListener('change', (e) => {
    const tout = e.target.closest('[data-tout-cocher]');
    if (tout) document.querySelectorAll(`${tout.dataset.toutCocher} input[name="ids[]"]`).forEach((c) => (c.checked = tout.checked));
});

// Consolidation : replier ou déplier les sous-niveaux d'une ligne de l'arbre.
document.querySelectorAll('[data-bascule]').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        const ouvert = bouton.getAttribute('aria-expanded') === 'true';
        bouton.setAttribute('aria-expanded', ouvert ? 'false' : 'true');
        bouton.querySelector('i').className = ouvert ? 'bi bi-chevron-right' : 'bi bi-chevron-down';
        const masquer = (cle, cacher) => document.querySelectorAll(`[data-parent="${cle}"]`).forEach((ligne) => {
            ligne.hidden = cacher;
            const sous = ligne.querySelector('[data-bascule]');
            // Les descendants d'un niveau replié restent masqués ; en dépliant, on respecte l'état propre de chaque niveau.
            if (cacher) masquer(ligne.dataset.noeud, true);
            else if (!sous || sous.getAttribute('aria-expanded') === 'true') masquer(ligne.dataset.noeud, false);
        });
        masquer(bouton.dataset.bascule, ouvert);
    });
});

// Formulaires AJAX (data-ajax) : après le gestionnaire « submit » ci-dessus.
activerAjax();
activerDevises();
activerAssistant();
activerOrganigrammes();
