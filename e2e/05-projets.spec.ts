import { choisirOption, expect, ouvrir, profil, succes, test } from './outils';

test('projet PIP : saisie en AJAX, rattachement d\'un PTBA, clôture motivée', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/projets');
    await page.getByTestId('nouveau-projet').click();

    // Erreurs de saisie affichées sous les champs, sans quitter le formulaire.
    await page.getByLabel('Code').fill('PIP-E2E');
    await page.getByLabel('Intitulé').fill('Projet de bout en bout');
    await page.getByLabel('Début').fill('2026-01-01');
    await page.getByLabel('Fin', { exact: false }).last().fill('2025-12-31');
    await page.getByLabel('Coût total (FCFA)').fill('90 000 000 000');
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.locator('[data-ajax-erreur]').first()).toBeVisible();
    await expect(page).toHaveURL(/\/projets\/creer$/);

    await page.getByLabel('Fin', { exact: false }).last().fill('2028-12-31');
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await succes(page, 'Projet créé');
    const urlProjet = page.url();

    // Le PTBA de démonstration est rattaché au projet depuis sa fiche.
    await page.goto('/ptbas');
    await page.getByRole('link', { name: 'PTBA-DPSE-2026', exact: true }).click();
    await page.getByRole('link', { name: 'Informations' }).click();
    await choisirOption(page, 'Projet PIP', /PIP-E2E/);
    await page.getByRole('button', { name: 'Enregistrer' }).click();
    await succes(page, '');
    await page.goto(urlProjet);
    await expect(page.getByTestId('ptbas-projet')).toContainText('PTBA-DPSE-2026');

    // Clôture motivée dans une fenêtre modale.
    const fenetre = await ouvrir(page, 'Clôturer');
    await fenetre.getByLabel('Motif').fill('Financement achevé (E2E)');
    await fenetre.getByRole('button', { name: 'Clôturer' }).click();
    await succes(page, 'Projet clôturé');
    await expect(page.getByTestId('statut-projet')).toHaveText('Clôturé');
    await expect(page.getByTestId('modifier-projet')).toHaveCount(0);
});
