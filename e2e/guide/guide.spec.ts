import { mkdirSync, writeFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { expect, profil, test } from '../outils';
import { GUIDES } from './contenu-profils';
import type { Etape } from './contenu';

/**
 * Génère les guides de l'administrateur, du comptable et du directeur : captures de l'application (données DÉMO),
 * prises avec le compte du profil, assemblées en PDF. Résultat : resources/guides/guide-<profil>.pdf (menu « Aide »).
 * Relancer à chaque évolution notable de l'interface : npm run guide:pdf
 */

const DOSSIER = 'test-results/guide';

async function aller(p: Page, e: Etape): Promise<void> {
    const reponse = await p.goto(e.url);
    if (reponse && reponse.status() >= 400) throw new Error(`page refusée (${reponse.status()})`);
    await p.waitForLoadState('networkidle');
    if (e.premierLien) {
        await p.locator('main a, .container a, .container-fluid a').filter({ hasText: e.premierLien }).first().click();
        await p.waitForLoadState('networkidle');
    }
    if (e.faire) await e.faire(p);
    if (e.clic) {
        await p.getByRole('button', { name: new RegExp(e.clic) }).first().click();
        await p.waitForTimeout(500);
    }
    if (e.menu) {
        await p.getByRole('navigation', { name: 'Menu principal' }).getByRole('button', { name: e.menu, exact: true }).click();
        await p.waitForTimeout(300);
    }
}

const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');

for (const guide of GUIDES) test(`génère le guide : ${guide.profil}`, async ({ browser }) => {
    const admin = await profil(browser, guide.courriel);
    mkdirSync(`${DOSSIER}/${guide.profil}`, { recursive: true });
    mkdirSync('resources/guides', { recursive: true });
    const echecs: string[] = [];
    let n = 0;
    const blocs: string[] = [];
    const sommaire: string[] = [];

    for (const [i, c] of guide.chapitres.entries()) {
        const num = i + 1;
        sommaire.push(`<li><a href="#c${num}">${num}. ${esc(c.titre)}</a></li>`);
        const figures: string[] = [];
        for (const cap of c.captures) {
            try {
                await aller(admin, cap);
                await admin.evaluate(() => window.scrollTo(0, 0));
                const haut = await admin.evaluate(() => document.documentElement.scrollHeight);
                const modale = (await admin.locator('.modal.show').count()) > 0;
                const jpg = await admin.screenshot({ type: 'jpeg', quality: 80, fullPage: haut <= 1500 && !modale });
                writeFileSync(`${DOSSIER}/${guide.profil}/${++n}.jpg`, jpg);
                figures.push(`<figure><img src="data:image/jpeg;base64,${jpg.toString('base64')}"><figcaption>${esc(cap.legende)}</figcaption></figure>`);
            } catch (err) {
                echecs.push(`${c.titre} › ${cap.legende} : ${(err as Error).message.split('\n')[0]}`);
            }
        }
        blocs.push(`<section class="chap" id="c${num}">
<h2><span>${num}</span> ${esc(c.titre)}</h2>
<p>${c.intro}</p>
${c.etapes ? `<h3>Pas à pas</h3><ol>${c.etapes.map((x) => `<li>${x}</li>`).join('')}</ol>` : ''}
${c.conseil ? `<div class="conseil"><b>À retenir.</b> ${c.conseil}</div>` : ''}
${figures.join('\n')}
</section>`);
    }
    console.log(echecs.length ? `CAPTURES EN ÉCHEC :\n${echecs.join('\n')}` : 'Toutes les captures ont réussi.');

    const html = `<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><style>
* { box-sizing: border-box; }
body { font: 10.5pt/1.5 'Segoe UI', Arial, sans-serif; color: #1f2933; margin: 0; }
.couv { height: 250mm; display: flex; flex-direction: column; justify-content: center; page-break-after: always; border-left: 10px solid #0b5ed7; padding-left: 14mm; }
.couv h1 { font-size: 30pt; margin: 0 0 6mm; color: #0b3d91; line-height: 1.15; }
.couv p { font-size: 13pt; color: #52606d; margin: 0 0 3mm; }
.couv small { color: #7b8794; margin-top: 18mm; }
h2 { font-size: 17pt; color: #0b3d91; border-bottom: 2px solid #0b5ed7; padding-bottom: 2mm; margin: 0 0 4mm; page-break-after: avoid; }
h2 span { display: inline-block; background: #0b5ed7; color: #fff; border-radius: 4px; padding: 0 8px; margin-right: 6px; }
h3 { font-size: 11.5pt; color: #0b3d91; margin: 5mm 0 2mm; page-break-after: avoid; }
.chap { page-break-before: always; }
ol { padding-left: 6mm; margin: 0 0 3mm; } li { margin-bottom: 1.5mm; }
.conseil { background: #eef4ff; border-left: 4px solid #0b5ed7; padding: 3mm 4mm; margin: 4mm 0; border-radius: 3px; }
figure { margin: 5mm 0; page-break-inside: avoid; text-align: center; }
figure img { max-width: 100%; max-height: 185mm; border: 1px solid #cbd2d9; border-radius: 4px; }
figcaption { font-size: 9pt; color: #52606d; margin-top: 1.5mm; font-style: italic; }
table { border-collapse: collapse; width: 100%; margin: 3mm 0; } td, th { border: 1px solid #cbd2d9; padding: 2mm 3mm; vertical-align: top; text-align: left; } th { background: #eef4ff; width: 32%; }
.sommaire { page-break-after: always; } .sommaire ul { list-style: none; padding: 0; } .sommaire li { padding: 2mm 0; border-bottom: 1px dotted #cbd2d9; font-size: 11.5pt; } .sommaire a { color: #1f2933; text-decoration: none; }
</style></head><body>
<div class="couv"><h1>${esc(guide.titre)}</h1><p>Plateforme PTBA et suivi budgétaire</p><p>${esc(guide.accroche)}</p><small>Captures réalisées sur les données de démonstration (« DÉMO ») — ${new Date().toLocaleDateString('fr-FR')}.</small></div>
<div class="sommaire"><h2>Sommaire</h2><ul>${sommaire.join('')}<li><a href="#annexes">Annexes : règles de contrôle et dépannage</a></li></ul>
<h3>Comment lire ce guide</h3><p>Chaque chapitre donne l'objectif, le pas à pas, les points à retenir puis les écrans. Les chapitres suivent l'ordre naturel du travail.</p></div>
${blocs.join('\n')}
<section class="chap" id="annexes"><h2><span>A</span> Annexes</h2><h3>Règles de contrôle de la plateforme</h3><table>${guide.regles.map(([a, b]) => `<tr><th>${a}</th><td>${b}</td></tr>`).join('')}</table>
<h3>Dépannage</h3><table>${guide.aide.map(([a, b]) => `<tr><th>${a}</th><td>${b}</td></tr>`).join('')}</table></section>
</body></html>`;

    const rendu = await admin.context().newPage();
    await rendu.setContent(html, { waitUntil: 'load' });
    await rendu.pdf({
        path: `resources/guides/guide-${guide.profil}.pdf`, format: 'A4', printBackground: true, displayHeaderFooter: true,
        headerTemplate: '<span></span>',
        footerTemplate: `<div style="width:100%;font-size:8px;color:#7b8794;padding:0 14mm;display:flex;justify-content:space-between"><span>${guide.titre.replace('\'', '&#39;')} — Plateforme PTBA</span><span>Page <span class="pageNumber"></span> / <span class="totalPages"></span></span></div>`,
        margin: { top: '16mm', bottom: '18mm', left: '14mm', right: '14mm' },
    });
    expect(echecs, 'captures en échec').toEqual([]);
});
