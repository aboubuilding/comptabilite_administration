import { expect, fenetreOuverte, profil, succes, test } from './outils';

test('financement par source : répartition d\'une composante bloquée sous l\'utilisé, programmation financière dans le budget', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/ptbas');
    await page.getByRole('link', { name: 'PTBA-DPSE-2026', exact: true }).click();
    const urlPtba = page.url().split('?')[0];

    // Budget par source à chaque niveau ; C1 est répartie par source dans la démonstration.
    await page.getByRole('link', { name: 'Financements par source' }).click();
    const c1 = page.getByTestId('financement-C1');
    await expect(c1).toContainText('répartie par source');

    // Baisser la part État de C1 sous ce que ses activités utilisent est refusé (option A).
    await c1.getByRole('link', { name: 'Répartir' }).click();
    const fenetre = await fenetreOuverte(page);
    await fenetre.getByLabel(/^ETAT — /).fill('20 000 000');
    await fenetre.getByLabel(/^BM — /).fill('35 000 000');
    await fenetre.getByRole('button', { name: 'Enregistrer la répartition' }).click();
    await expect(fenetre.getByRole('alert').first()).toContainText('Composante C1, source ETAT');

    // Programmation financière : la somme des mois ne dépasse pas le budget de l'activité (35 000 000, déjà programmés).
    await page.goto(`${urlPtba}?onglet=suivi`);
    await expect(page.getByTestId('programmation-A1.1')).toContainText('8 000 000');
    await page.getByTestId('programmation-A1.1').getByRole('link', { name: 'A1.1' }).click();
    await page.getByLabel('Janvier (FCFA)').fill('1 000 000');
    await page.getByRole('button', { name: 'Enregistrer la programmation' }).click();
    await expect(page.locator('[data-ajax-erreur]').first()).toContainText('dépasse son budget');
    await page.getByLabel('Octobre (FCFA)').fill('8 000 000');
    await page.getByRole('button', { name: 'Enregistrer la programmation' }).click();
    await succes(page, 'Programmation financière de l\'activité A1.1 enregistrée');
    await expect(page.getByTestId('programmation-A1.1')).toContainText('1 000 000');
});
