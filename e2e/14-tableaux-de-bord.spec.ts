import { expect, profil, test } from './outils';

/* Lot 11 : tableau de bord de la plateforme et alertes du tableau de bord d'organisation. */

test('l\'administrateur général consulte l\'exécution consolidée, organisation par organisation', async ({ browser }) => {
    const page = await profil(browser, 'superadmin@demo.test');
    await page.goto('/plateforme/organisations');
    await page.getByRole('navigation', { name: 'Menu principal' }).getByRole('button', { name: 'Plateforme', exact: true }).click();
    await page.getByRole('link', { name: 'Tableau de bord' }).click();
    await expect(page).toHaveURL(/plateforme\/tableau-de-bord/);
    const tableau = page.getByTestId('par-organisation');
    await expect(tableau).toContainText('Ministère DÉMO de la Planification');
    await expect(tableau).toContainText('Agence DÉMO de l\'Eau');
    const credit = (await page.getByTestId('total-credit').innerText()).replace(/\D/g, '');
    expect(credit.length).toBeGreaterThan(3);
    await expect(page.getByTestId('a-approuver')).toContainText('Office DÉMO des Archives');
    // Chaque consultation figure dans le journal de la plateforme.
    await page.goto('/plateforme/journal?action=consultation_tableau_plateforme');
    await expect(page.locator('table')).toContainText('consultation tableau plateforme');
});

test('le tableau de bord d\'une organisation signale les saisies en attente et les écarts', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/tableau-de-bord?exercice_id=tous');
    await expect(page.getByTestId('kpi-en-attente-de-validation')).toBeVisible();
    await expect(page.getByTestId('alertes-ecarts')).toBeVisible();
});
