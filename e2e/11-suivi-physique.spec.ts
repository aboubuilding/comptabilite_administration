import { expect, profil, test } from './outils';

/* Lot 8 : écarts entre avancement physique et avancement financier. */

test('les écarts physique et financier se lisent par composante et activité, et s\'exportent', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/suivi-physique');
    await page.getByRole('link', { name: 'Écarts physique et financier' }).click();
    await expect(page).toHaveURL(/suivi-physique\/ecarts/);
    const tableau = page.getByTestId('ecarts');
    await expect(tableau).toContainText('C1');
    await expect(tableau).toContainText('Physique');
    await expect(page.getByTestId('ecart-physique')).not.toBeEmpty();
    await expect(page.getByTestId('ecart-financier')).not.toBeEmpty();
    // Les mêmes chiffres s'exportent en Excel.
    const [fichier] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Excel' }).click()]);
    expect(fichier.suggestedFilename()).toMatch(/\.xlsx$/);
    await page.getByRole('link', { name: 'Réalisations' }).click();
    await expect(page).toHaveURL(/suivi-physique(\?|$)/);
});
