import { connecter, expect, MOT_DE_PASSE, profil, succes, surveiller, test } from './outils';

test('la page publique présente la solution et ses deux boutons', async ({ page }) => {
    surveiller(page);
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Pilotez vos budgets, maîtrisez vos dépenses, mesurez vos performances');
    await expect(page.getByRole('link', { name: 'Connexion' }).first()).toBeVisible();
    await expect(page.getByRole('link', { name: 'Créer une organisation' }).first()).toBeVisible();
});

test('une organisation s\'inscrit, le Super Administrateur l\'active, son administrateur se connecte', async ({ page, browser }) => {
    surveiller(page);
    await page.goto('/inscription');
    await page.getByLabel('Sigle').fill('E2E-ORG');
    await page.getByLabel('Nom de l\'organisation').fill('Organisation créée par les tests');
    await page.getByLabel('Nom complet').fill('Responsable E2E');
    await page.getByLabel('Courriel de connexion').fill('responsable@e2e.test');
    await page.getByLabel('Mot de passe', { exact: false }).first().fill(MOT_DE_PASSE);
    await page.getByLabel('Confirmation du mot de passe').fill(MOT_DE_PASSE);
    await page.getByRole('button', { name: 'Envoyer la demande' }).click();
    await succes(page, 'Votre demande est enregistrée');

    const superAdmin = await profil(browser, 'superadmin@demo.test');
    await superAdmin.goto('/plateforme/organisations?statut=en_attente');
    await superAdmin.getByRole('row', { name: /E2E-ORG/ }).getByRole('link', { name: 'Ouvrir' }).click();
    await expect(superAdmin.getByTestId('entree-impossible')).toBeVisible();
    await superAdmin.getByRole('button', { name: 'Approuver et activer' }).click();
    await succes(superAdmin, 'Organisation activée');

    await connecter(page, 'responsable@e2e.test');
    await expect(page.getByTestId('organisation-active')).toHaveText('Organisation créée par les tests');
});

test('les trois profils : l\'administrateur fait tout, le comptable saisit, le directeur consulte', async ({ browser }) => {
    const admin = await profil(browser, 'admin@demo.test');
    const menu = admin.getByRole('navigation', { name: 'Menu principal' });
    // Menu horizontal : bien plus large que haut, et chaque rubrique se déroule.
    const boite = (await menu.boundingBox())!;
    expect(boite.width).toBeGreaterThan(boite.height * 8);
    await menu.getByRole('button', { name: 'Administration' }).click();
    await expect(menu.getByRole('link', { name: 'Utilisateurs' })).toBeVisible();
    await expect(menu.getByText('Rôles et permissions')).toHaveCount(0);
    // La validation est facultative par phase (lot 6) : la file des saisies à valider est offerte à qui peut valider.
    await menu.getByRole('button', { name: 'Exécution', exact: true }).click();
    await expect(menu.getByRole('link', { name: 'Saisies à valider' })).toBeVisible();

    const comptable = await profil(browser, 'comptable@demo.test');
    const menuComptable = comptable.getByRole('navigation', { name: 'Menu principal' });
    await menuComptable.getByRole('button', { name: 'PTBA', exact: true }).click();
    await expect(menuComptable.getByRole('link', { name: 'Créer un PTBA' })).toBeVisible();
    await expect(menuComptable.getByRole('button', { name: 'Administration' })).toHaveCount(0);
    await expect(menuComptable.getByRole('button', { name: 'Audit' })).toHaveCount(0);
    expect((await comptable.goto('/administration/utilisateurs'))!.status()).toBe(403);

    const directeur = await profil(browser, 'directeur@demo.test');
    await directeur.goto('/ptbas');
    await expect(directeur.getByRole('link', { name: 'PTBA-DPSE-2026', exact: true })).toBeVisible();
    await expect(directeur.getByRole('link', { name: 'Nouveau PTBA' })).toHaveCount(0);
    await directeur.goto('/depenses');
    await expect(directeur.getByRole('link', { name: /Nouvelle dépense/ })).toHaveCount(0);
    await expect(directeur.getByRole('navigation', { name: 'Menu principal' }).getByRole('link', { name: 'Saisies à valider' })).toHaveCount(0);
    await directeur.getByTestId('liste-depenses').locator('tbody a').first().click();
    await expect(directeur.getByTestId('evenements')).toBeVisible();
    await expect(directeur.getByRole('button', { name: /Saisir|Annuler|Rectifier|Modifier/ })).toHaveCount(0);
    expect((await directeur.goto('/depenses/creer'))!.status()).toBe(403);
});

test('une organisation ne voit jamais les données d\'une autre', async ({ browser }) => {
    const a = await profil(browser, 'comptable@demo.test');
    await a.goto('/depenses?exercice_id=tous');
    const url = await a.getByTestId('liste-depenses').locator('tbody a').first().getAttribute('href');

    const b = await profil(browser, 'comptable.eau@demo.test');
    expect((await b.goto(url!))!.status()).toBe(404);
    await b.goto('/depenses?exercice_id=tous');
    await expect(b.getByTestId('organisation-active')).toContainText('Eau');
    await expect(b.getByTestId('liste-depenses')).not.toContainText('Première tranche de formation');
});

test('le menu s\'ouvre sur un écran de smartphone', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.setViewportSize({ width: 390, height: 780 });
    await page.goto('/ptbas');
    const lien = page.getByRole('navigation', { name: 'Menu principal' }).getByRole('link', { name: 'Activités' });
    await expect(lien).not.toBeInViewport();
    await page.getByRole('button', { name: 'Ouvrir le menu' }).click();
    await page.getByRole('navigation', { name: 'Menu principal' }).getByRole('button', { name: 'PTBA', exact: true }).click();
    await expect(lien).toBeInViewport();
});
