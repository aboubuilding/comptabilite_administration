import { expect, ouvrir, profil, succes, test } from './outils';

test('circuits : le brouillon se compose et se publie, la version publiée ne change plus, le comptable consulte', async ({ browser }) => {
    const admin = await profil(browser, 'admin@demo.test');
    await admin.goto('/circuits');
    await expect(admin.getByTestId('circuit-DEFAUT')).toContainText('Ordonnancement → Engagement → Décaissement');
    await expect(admin.getByTestId('circuit-DEFAUT')).toContainText('v2'); // brouillon de démonstration
    await admin.getByTestId('circuit-DEFAUT').getByRole('link', { name: 'DEFAUT' }).click();

    // Brouillon v2 de démonstration, avec un visa : une seconde phase « Engagement » y est refusée.
    await expect(admin.getByTestId('phases')).toContainText('Visa du contrôleur financier');
    // Le brouillon se lit en organigramme ; un clic sur une phase ouvre sa modification.
    const organigramme = admin.getByTestId('organigramme');
    await expect(organigramme.locator('.node').first()).toBeVisible();
    await organigramme.locator('.node').filter({ hasText: 'Visa du contrôleur' }).click();
    await expect(admin.locator('.modal.show')).toContainText('Modifier la phase');
    await admin.locator('.modal.show').getByRole('button', { name: 'Fermer', exact: true }).click();
    await expect(admin.locator('.modal.show')).toHaveCount(0);
    await admin.screenshot({ path: 'test-results/captures/circuit-organigramme.png', fullPage: true });
    const fenetre = await ouvrir(admin, 'Ajouter une phase');
    await fenetre.getByLabel('Libellé').fill('Second engagement');
    await fenetre.getByLabel('Type').selectOption('engagement');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(fenetre.getByRole('alert').first()).toContainText('une seule par circuit');
    await fenetre.getByRole('button', { name: 'Fermer', exact: true }).click();
    await expect(fenetre).toBeHidden();

    // Le visa monte en tête, puis la version 2 est publiée et remplace la version 1.
    await admin.getByRole('button', { name: /^Monter Visa du contrôleur/ }).click();
    await succes(admin, 'Ordre des phases modifié');
    await admin.getByRole('button', { name: 'Monter Visa du contrôleur financier (DÉMO)' }).click();
    await succes(admin, 'Ordre des phases modifié');
    await expect(admin.getByTestId('phase-1')).toContainText('Visa du contrôleur financier');
    await admin.getByRole('button', { name: 'Publier la version 2' }).click();
    await succes(admin, 'Version 2 publiée');
    await expect(admin.getByTestId('versions')).toContainText('v1 · Retirée');
    await expect(admin.getByRole('button', { name: 'Ajouter une phase' })).toHaveCount(0);
    await expect(admin.getByTestId('nouvelle-version')).toBeVisible();

    // Le comptable consulte sans pouvoir modifier.
    const comptable = await profil(browser, 'comptable@demo.test');
    await comptable.goto('/circuits');
    await expect(comptable.getByTestId('circuit-DEFAUT')).toContainText('Visa du contrôleur financier (DÉMO) (validée) → Ordonnancement → Engagement → Décaissement');
    await expect(comptable.getByRole('button', { name: 'Nouveau circuit' })).toHaveCount(0);
});
