import { choisirOption, expect, ouvrir, profil, succes, test } from './outils';

test('réimport : le PTBA exporté puis réimporté tel quel ne crée rien en double', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/ptbas');
    await page.getByRole('link', { name: 'PTBA-DPSE-2026', exact: true }).click();

    const [fichier] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Excel', exact: true }).click()]);
    const chemin = test.info().outputPath('export.xlsx');
    await fichier.saveAs(chemin);

    await page.goto('/imports');
    const fenetre = await ouvrir(page, 'Téléverser un fichier');
    await choisirOption(page, 'PTBA destinataire', /PTBA-DPSE-2026/);
    await fenetre.getByLabel('Classeur .xlsx (5 Mo)').setInputFiles(chemin);
    await fenetre.getByRole('button', { name: 'Contrôler le fichier' }).click();

    // Chaque ligne est reconnue par son code : rien de nouveau, rien de modifié, rien de retiré.
    await expect(page.getByTestId('etats-import')).toContainText('Inchangée');
    await expect(page.getByTestId('etats-import')).not.toContainText('Nouvelle');
    await expect(page.getByTestId('etats-import')).not.toContainText('Mise à jour');
    await expect(page.getByTestId('retraits')).toHaveCount(0);
    await page.getByRole('button', { name: 'Importer dans le PTBA' }).click();
    await succes(page, 'Import terminé');
});
