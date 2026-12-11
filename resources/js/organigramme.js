// Circuit de la dépense en organigramme (plugin jQuery « orgchart », servi en local).
// Les étapes viennent du serveur (data-organigramme) ; leurs textes sont échappés ici, le plugin insérant du HTML.
import $ from 'jquery';
import 'orgchart';
import { Modal } from 'bootstrap';

const echapper = (texte) => $('<div>').text(texte).html();

export function activerOrganigrammes() {
    $('[data-organigramme]').each(function () {
        const etapes = JSON.parse(this.dataset.organigramme);
        // Un circuit est une chaîne : chaque phase a pour enfant la suivante.
        const chaine = etapes.reduceRight((suivante, etape) => ({ ...etape, children: suivante ? [suivante] : [] }), null);

        $(this).orgchart({
            data: chaine,
            nodeTemplate: (n) => `<div class="title">${echapper(n.titre)}</div>`
                + `<div class="content">${(n.lignes || []).map((l) => `<div>${echapper(l)}</div>`).join('')}</div>`,
        });

        $(this).on('click', '.node', function () {
            const fenetre = document.getElementById($(this).data('nodeData')?.modale || '');
            if (fenetre) Modal.getOrCreateInstance(fenetre).show();
        });
        $(this).find('.node').each(function () {
            if ($(this).data('nodeData')?.modale) $(this).addClass('cliquable').attr({ role: 'button', tabindex: 0 });
        }).on('keydown', (e) => {
            if (e.key === 'Enter') $(e.currentTarget).trigger('click');
        });
    });
}
