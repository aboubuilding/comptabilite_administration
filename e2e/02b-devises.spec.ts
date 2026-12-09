import { choisirOption, expect, ouvrir, profil, succes, test } from './outils';

test('dépense en euro : taux prérempli, contre-valeur affichée puis enregistrée en FCFA', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/depenses/creer');
    await choisirOption(page, 'Ligne budgétaire et source de financement', /PTBA-DPSE-2026 · A1\.1 .* — ETAT /);
    await page.getByLabel('Objet').fill('Mission d\'expertise E2E');
    await page.getByLabel('Ou autre bénéficiaire').fill('Expert international');

    // En FCFA, ni taux ni contre-valeur.
    const taux = page.getByLabel('Taux de change (FCFA pour 1 unité)');
    await expect(taux).toBeHidden();
    await choisirOption(page, 'Devise', /^EUR/);
    await expect(taux).toHaveValue('655,957');
    await page.getByLabel('Montant *', { exact: true }).fill('1 000');
    await expect(page.locator('[data-contre-valeur] output')).toHaveText('655 957 FCFA');
    await taux.fill('656');
    await expect(page.locator('[data-contre-valeur] output')).toHaveText('656 000 FCFA');
    await taux.fill('655,957');
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).click();

    await expect(page.locator('h1')).toContainText('Dépense DEP-');
    await expect(page.getByTestId('phase-1')).toContainText('655 957');
    await expect(page.getByTestId('evenements')).toContainText('1 000 EUR × 655,957');

    // La rectification s'exprime dans la devise de la saisie, à son taux.
    const fenetre = await ouvrir(page, 'Rectifier');
    await expect(fenetre).toContainText('Montant actuel : 1 000 EUR');
    await fenetre.getByLabel('Nouveau montant (EUR)').fill('800');
    await fenetre.getByLabel('Motif').fill('Mission écourtée');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await succes(page, 'Rectification enregistrée');
    await page.reload();
    await expect(page.getByTestId('phase-1')).toContainText('524 765,6');
});

test('l\'administrateur gère les devises ; le comptable les consulte', async ({ browser }) => {
    const admin = await profil(browser, 'admin@demo.test');
    await admin.goto('/referentiels/devises');
    const fenetre = await ouvrir(admin, /Nouveau|Ajouter/);
    await fenetre.getByLabel('Code ISO').fill('GBP');
    await fenetre.getByLabel('Libellé').fill('Livre sterling');
    await fenetre.getByLabel('Parité en FCFA (taux proposé, facultatif)').fill('780.5');
    await fenetre.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await succes(admin, 'Enregistrement effectué');
    await expect(admin.locator('table')).toContainText('Livre sterling');

    const comptable = await profil(browser, 'comptable@demo.test');
    await comptable.goto('/referentiels/devises');
    await expect(comptable.locator('table')).toContainText('GBP');
    await expect(comptable.getByRole('button', { name: /Nouveau|Ajouter/ })).toHaveCount(0);
});
