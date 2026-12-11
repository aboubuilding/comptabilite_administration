import { expect, test as base } from '@playwright/test';
import type { Browser, BrowserContext, Locator, Page } from '@playwright/test';

export const MOT_DE_PASSE = 'Demo@PTBA2026';
const sessions = new Map<string, Awaited<ReturnType<import('@playwright/test').BrowserContext['storageState']>>>();

/** Erreurs de console (dont les refus de la politique de sécurité de contenu). */
export const erreurs: string[] = [];
const ouverts: BrowserContext[] = [];

export const test = base.extend<{ sansErreurConsole: void }>({
    sansErreurConsole: [async ({}, use) => {
        erreurs.length = 0;
        await use();
        await Promise.all(ouverts.splice(0).map((c) => c.close()));
        expect(erreurs, 'erreurs JavaScript ou serveur').toEqual([]);
    }, { auto: true }],
});

export function surveiller(page: Page): void {
    page.on('pageerror', (e) => erreurs.push(e.message));
    page.on('console', (m) => {
        // Les réponses 403/404/422 volontairement testées apparaissent en console : seules les autres comptent.
        if (m.type() === 'error' && !/status of (403|404|419|422|429)/.test(m.text())) erreurs.push(m.text());
    });
    page.on('response', (r) => { if (r.status() >= 500) erreurs.push(`${r.status()} ${r.url()}`); });
    page.on('dialog', (d) => d.accept());
}

/** Page connectée avec le profil demandé (session réutilisée d'un test à l'autre). */
export async function profil(browser: Browser, email: string): Promise<Page> {
    const etat = sessions.get(email);
    const contexte = await browser.newContext(etat ? { storageState: etat } : {});
    ouverts.push(contexte);
    const page = await contexte.newPage();
    surveiller(page);
    if (!etat) {
        await connecter(page, email);
        sessions.set(email, await contexte.storageState());
    }
    return page;
}

export async function connecter(page: Page, email: string, motDePasse = MOT_DE_PASSE): Promise<void> {
    await page.goto('/connexion');
    await page.getByLabel('Courriel').fill(email);
    await page.getByLabel('Mot de passe').fill(motDePasse);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).not.toHaveURL(/\/connexion/);
}

export const aujourdhui = (): string => new Date().toISOString().slice(0, 10);

export const piece = (nom = 'justificatif.pdf') => ({
    name: nom,
    mimeType: 'application/pdf',
    buffer: Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n'),
});

/** La fenêtre modale affichée, prête à la saisie : le curseur est placé dans son premier champ. */
export async function fenetreOuverte(page: Page): Promise<Locator> {
    const fenetre = page.locator('.modal.show');
    await expect(fenetre).toBeVisible();
    await expect(fenetre.locator('.modal-body :is(input, select, textarea):focus')).toHaveCount(1);
    return fenetre;
}

/** Ouvre une fenêtre à partir d'un bouton de la page. */
export async function ouvrir(page: Page, bouton: string | RegExp): Promise<Locator> {
    await page.getByRole('button', { name: bouton }).first().click();
    return fenetreOuverte(page);
}

/** Menu « Actions » d'un niveau de l'arbre d'un PTBA. */
export async function action(page: Page, bouton: string, libelle: string): Promise<void> {
    await page.getByRole('button', { name: bouton, exact: true }).click();
    await page.locator('.dropdown-menu.show').getByText(libelle, { exact: true }).click();
}

/** Joint une pièce de la nature demandée sur la fiche affichée. */
export async function joindre(page: Page, nature: string): Promise<void> {
    const fenetre = await ouvrir(page, 'Joindre une pièce');
    await fenetre.locator('select[name=categorie]').selectOption(nature);
    await fenetre.locator('input[type=file]').setInputFiles(piece(`${nature}.pdf`));
    await fenetre.getByRole('button', { name: 'Joindre', exact: true }).click();
    await succes(page, 'Pièce jointe ajoutée');
}

export async function succes(page: Page, texte: string | RegExp): Promise<void> {
    await expect(page.getByTestId('succes')).toContainText(texte);
}

export async function choisirOption(page: Page, libelleChamp: string, motif: RegExp): Promise<void> {
    // Un libellé terminé par « * » désigne exactement un champ obligatoire.
    const select = page.getByLabel(libelleChamp, { exact: libelleChamp.endsWith('*') });
    const valeur = await select.locator('option', { hasText: motif }).first().getAttribute('value');
    await select.selectOption(valeur!);
}

export { expect };

/** Étape 1 de l'assistant : le PTBA, l'activité, puis le montant pris sur chaque source. */
export async function imputer(page: Page, activite: string, montants: Record<string, string>, ptba = /PTBA-DPSE-2026/): Promise<void> {
    const liste = page.locator('[data-ptba]');
    const valeur = (await liste.locator('option', { hasText: ptba }).first().getAttribute('value'))!;
    if ((await liste.inputValue()) !== valeur) await liste.selectOption(valeur);
    await page.getByTestId(`activite-${activite}`).check();
    for (const [source, montant] of Object.entries(montants)) await page.getByTestId(`part-${activite}-${source}`).fill(montant);
}

export const suivant = (page: Page) => page.getByRole('button', { name: 'Suivant' }).click();

/** Dernières étapes : première saisie (date du jour), vérification, enregistrement. */
export async function terminerDepense(page: Page): Promise<void> {
    await suivant(page);
    await suivant(page);
    await page.getByRole('button', { name: 'Enregistrer la dépense' }).click();
}
