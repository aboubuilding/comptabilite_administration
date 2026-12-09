import { expect, profil, test } from './outils';

/* Lot 9 : bénéficiaires enregistrés, fiche et état des paiements par tiers. */

test('l\'administrateur crée un bénéficiaire ; sa fiche montre les dépenses ; le directeur consulte seulement', async ({ browser }) => {
    const admin = await profil(browser, 'admin@demo.test');
    await admin.goto('/referentiels/beneficiaires');
    await expect(admin.locator('table')).toContainText('Association des femmes de Kara DÉMO');
    // Formulaire de plus de quatre champs : page dédiée.
    await admin.getByRole('link', { name: 'Ajouter' }).click();
    await admin.getByLabel('Code').fill('B777');
    await admin.getByLabel('Nom ou dénomination').fill('Coopérative de Dapaong');
    await admin.getByLabel('Type').selectOption('association');
    await admin.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(admin.locator('table')).toContainText('Coopérative de Dapaong');

    // Fiche d'un bénéficiaire de la démonstration : sa dépense et ses montants.
    await admin.getByRole('row', { name: /Association des femmes de Kara/ }).getByRole('link', { name: 'Fiche' }).click();
    await expect(admin.getByTestId('depenses-beneficiaire')).toContainText('Appui aux associations locales');
    await expect(admin.getByTestId('kpi-engage')).toContainText('1 500 000');

    const directeur = await profil(browser, 'directeur@demo.test');
    await directeur.goto('/referentiels/beneficiaires');
    await expect(directeur.locator('table')).toContainText('Coopérative de Dapaong');
    await expect(directeur.getByRole('link', { name: 'Ajouter' })).toHaveCount(0);
});

test('l\'état des paiements par tiers distingue fournisseurs et bénéficiaires et totalise comme la situation', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/situation?exercice_id=tous');
    const engage = (await page.getByTestId('total-engage').innerText()).replace(/\D/g, '');
    await page.goto('/etats/tiers?exercice_id=tous');
    const etat = page.getByTestId('etat');
    await expect(etat).toContainText('Bénéficiaire enregistré');
    await expect(etat).toContainText('Fournisseur');
    await expect(etat).toContainText('Association des femmes de Kara DÉMO');
    const total = await etat.getByRole('row', { name: /^TOTAL/ }).innerText();
    expect(total.replace(/\D/g, '')).toContain(engage.replace(/^0+/, ''));
});
