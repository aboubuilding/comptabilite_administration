import { expect, profil, test } from './outils';

/* Lot 10 : file des saisies à valider, notifications, dépenses par rubrique PIP. */

test('l\'administrateur trouve la file de validation et ses notifications ; le directeur n\'a pas la file', async ({ browser }) => {
    const admin = await profil(browser, 'admin@demo.test');
    await admin.goto('/tableau-de-bord');
    await expect(admin.getByTestId('cloche')).toBeVisible();
    await admin.getByRole('navigation', { name: 'Menu principal' }).getByRole('button', { name: 'Exécution', exact: true }).click();
    await admin.getByRole('link', { name: 'Saisies à valider' }).click();
    await expect(admin).toHaveURL(/\/validations/);
    await expect(admin.getByTestId('a-valider-liste')).toBeVisible();
    await admin.getByTestId('cloche').click();
    await expect(admin).toHaveURL(/\/notifications/);
    await expect(admin.getByTestId('notifications')).toBeVisible();

    const directeur = await profil(browser, 'directeur@demo.test');
    const reponse = await directeur.goto('/validations');
    expect(reponse?.status()).toBe(403);
});

test('l\'état par rubrique PIP sépare les dépenses inscrites au PIP et les dépenses hors PIP', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/etats/pip-rubriques?exercice_id=tous');
    const etat = page.getByTestId('etat');
    await expect(etat).toContainText('Hors PIP');
    await expect(etat.getByRole('row', { name: /^TOTAL/ })).toBeVisible();
});
