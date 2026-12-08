import { statSync } from 'node:fs';
import { action, choisirOption, expect, fenetreOuverte, ouvrir, profil, succes, test } from './outils';

test('composantes, activités, budgets plafonnés, résultats attendus, budget figé, export puis import Excel', async ({ browser }) => {
    test.setTimeout(180_000);
    const page = await profil(browser, 'comptable@demo.test');

    const creerPtba = async (code: string) => {
        await page.goto('/tableau-de-bord');
        await page.getByRole('navigation', { name: 'Menu principal' }).getByRole('button', { name: 'PTBA', exact: true }).click();
        await page.getByRole('link', { name: 'Créer un PTBA' }).click();
        await page.getByLabel('Code').fill(code);
        await page.getByLabel('Intitulé').fill('Plan créé par les tests');
        await choisirOption(page, 'Exercice *', /2026/);
        await choisirOption(page, 'Direction responsable', /Systèmes/);
        await choisirOption(page, 'Responsable *', /Pascal/);
        await page.getByRole('button', { name: 'Enregistrer' }).click();
        await succes(page, 'PTBA créé');
        return page.url().split('?')[0];
    };
    const urlPtba = await creerPtba('PTBA-E2E-2026');
    await expect(page.getByTestId('statut-ptba')).toHaveText('En cours');

    // 1. Composante avec son budget, en fenêtre modale.
    await action(page, 'Actions du PTBA PTBA-E2E-2026', 'Ajouter une composante');
    let fenetre = await fenetreOuverte(page);
    await fenetre.getByLabel('Code').fill('E2E-C1');
    await fenetre.getByLabel('Intitulé').fill('Composante de test');
    await fenetre.getByLabel('Budget de la composante (FCFA)').fill('10 000 000');
    await fenetre.getByRole('button', { name: 'Ajouter' }).click();
    await expect(page.getByTestId('enveloppe-E2E-C1')).toContainText('10 000 000');

    // Ni axe ni objectif : une composante reçoit une sous-composante, une activité ou un budget.
    await page.getByRole('button', { name: 'Actions E2E-C1', exact: true }).click();
    const menu = page.locator('.dropdown-menu.show');
    for (const libelle of ['Ajouter une composante', 'Ajouter une activité', 'Gérer le budget']) {
        await expect(menu.getByText(libelle, { exact: true })).toBeVisible();
    }
    await expect(menu).not.toContainText(/axe|objectif/i);
    await page.keyboard.press('Escape');

    // 2. Activité, depuis les actions de la composante.
    await action(page, 'Actions E2E-C1', 'Ajouter une activité');
    await page.getByLabel('Code').fill('E2E-A1');
    await page.getByLabel('Intitulé').fill('Activité de test');
    await page.getByLabel('Début').fill('2026-02-01');
    await page.getByLabel('Fin').fill('2026-12-15');
    await choisirOption(page, 'Responsable', /Pascal/);
    await page.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await expect(page.getByTestId('niveau-E2E-C1').getByTestId('niveau-E2E-A1')).toBeVisible();

    // 3. Budgétiser par source, dans la fenêtre de la fiche : l'activité ne dépasse pas le budget de la composante.
    await action(page, 'Actions E2E-A1', 'Budgétiser par source');
    fenetre = await fenetreOuverte(page);
    await fenetre.getByLabel('Budget (FCFA)').fill('12 000 000');
    await fenetre.getByLabel(/^ETAT — /).fill('12000000');
    await fenetre.getByRole('button', { name: 'Enregistrer le budget' }).click();
    await expect(fenetre.getByRole('alert').first()).toContainText('Budget de la composante E2E-C1 dépassé');
    await fenetre.getByLabel('Budget (FCFA)').fill('8 000 000');
    await fenetre.getByLabel(/^ETAT — /).fill('8000000');
    await fenetre.getByRole('button', { name: 'Enregistrer le budget' }).click();
    await succes(page, 'Budget de l\'activité E2E-A1 enregistré');
    await expect(page.getByTestId('budget-sources-total')).toContainText('8 000 000');
    await page.goto(urlPtba);
    await expect(page.getByTestId('enveloppe-E2E-C1')).toContainText('2 000 000'); // reste à répartir

    // 4. Gérer le budget : pas sous le montant réparti.
    await action(page, 'Actions E2E-C1', 'Gérer le budget');
    fenetre = await fenetreOuverte(page);
    await fenetre.getByLabel('Budget de la composante (FCFA)').fill('7000000');
    await fenetre.getByRole('button', { name: 'Enregistrer le budget' }).click();
    fenetre = await fenetreOuverte(page);
    await expect(fenetre.getByRole('alert')).toContainText('dépassé');
    await fenetre.getByLabel('Budget de la composante (FCFA)').fill('15000000');
    await fenetre.getByRole('button', { name: 'Enregistrer le budget' }).click();
    await succes(page, 'Budget de la composante enregistré');

    // 5. Sous-composante.
    await action(page, 'Actions E2E-C1', 'Ajouter une composante');
    fenetre = await fenetreOuverte(page);
    await fenetre.getByLabel('Code').fill('E2E-C1.1');
    await fenetre.getByLabel('Intitulé').fill('Sous-composante de test');
    await fenetre.getByLabel('Budget de la composante (FCFA)').fill('3000000');
    await fenetre.getByRole('button', { name: 'Ajouter' }).click();
    await expect(page.getByTestId('niveau-E2E-C1').getByTestId('niveau-E2E-C1.1')).toBeVisible();

    // 6. Résultat attendu de l'activité.
    await action(page, 'Actions E2E-A1', 'Modifier et résultats attendus');
    fenetre = await ouvrir(page, 'Ajouter un résultat attendu');
    await fenetre.getByLabel('Résultat attendu').fill('Agents formés E2E');
    await fenetre.getByLabel('Unité').fill('agents');
    await fenetre.getByLabel('Cible de l\'année').fill('40');
    await fenetre.getByRole('button', { name: 'Ajouter' }).click();
    await expect(page.getByTestId('resultats-attendus')).toContainText('Agents formés E2E');
    await page.goto(urlPtba);
    await expect(page.getByTestId('resultats-E2E-A1')).toContainText('Agents formés E2E');

    // 7. Budget initial figé, puis écart avec le budget actualisé.
    await action(page, 'Actions du PTBA PTBA-E2E-2026', 'Figer le budget initial');
    await succes(page, 'Budget initial figé');
    await expect(page.getByTestId('ecart-initial')).toContainText('8 000 000');

    // 8. Export Excel puis import dans un PTBA vide.
    await page.getByRole('button', { name: 'Actions du PTBA PTBA-E2E-2026', exact: true }).click();
    const [fichier] = await Promise.all([page.waitForEvent('download'),
        page.locator('.dropdown-menu.show').getByText('Exporter en Excel', { exact: true }).click()]);
    expect(fichier.suggestedFilename()).toBe('ptba-e2e-2026.xlsx');
    const chemin = test.info().outputPath('export.xlsx');
    await fichier.saveAs(chemin);

    const urlCopie = await creerPtba('PTBA-E2E-COPIE');
    await action(page, 'Actions du PTBA PTBA-E2E-COPIE', 'Importer depuis Excel');
    fenetre = await ouvrir(page, 'Téléverser un fichier');
    await fenetre.getByLabel('Classeur .xlsx (5 Mo)').setInputFiles(chemin);
    await fenetre.getByRole('button', { name: 'Contrôler le fichier' }).click();
    await page.getByRole('button', { name: 'Importer dans le PTBA' }).click();
    await succes(page, 'Import terminé');
    await page.goto(urlCopie);
    await expect(page.getByTestId('niveau-E2E-C1').getByTestId('niveau-E2E-A1')).toBeVisible();
    await expect(page.getByTestId('enveloppe-E2E-C1')).toContainText('15 000 000');
    await expect(page.getByTestId('chiffres-ptba')).toContainText('8 000 000');
    expect(urlCopie).not.toBe(urlPtba);
});

test('une fenêtre en erreur se rouvre avec le message et la saisie', async ({ browser }) => {
    const page = await profil(browser, 'admin@demo.test');
    await page.goto('/referentiels/directions');
    const fenetre = await ouvrir(page, 'Ajouter');
    await fenetre.getByLabel('Code').fill('DAF');
    await fenetre.getByLabel('Libellé').fill('Doublon volontaire');
    await fenetre.getByRole('button', { name: 'Ajouter' }).click();
    const rouverte = await fenetreOuverte(page);
    await expect(rouverte.getByRole('alert')).toBeVisible();
    await expect(rouverte.getByLabel('Libellé')).toHaveValue('Doublon volontaire');
});

test('le budget initial figé répartit 100 000 000 FCFA en 40, 35, 15 et 10 %', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/ptbas');
    await page.getByRole('link', { name: 'PTBA-DPSE-2026', exact: true }).click();
    await page.getByRole('link', { name: 'Financements par source' }).click();
    await expect(page.getByTestId('budget-total')).toContainText('102 000 000');
    const version = await page.getByLabel('Budget affiché').locator('option', { hasText: 'initial' }).getAttribute('value');
    await page.getByLabel('Budget affiché').selectOption(version!);
    await expect(page.getByTestId('budget-total')).toContainText('100 000 000');
    const table = page.getByTestId('financements-ptba');
    for (const [code, part] of [['ETAT', '40,00 %'], ['BM', '35,00 %'], ['UE', '15,00 %'], ['PNUD', '10,00 %']]) {
        await expect(table.getByRole('row', { name: new RegExp(`^${code} `) })).toContainText(part);
    }
    await expect(page.getByRole('button', { name: 'Définir le budget et les contributions' })).toHaveCount(0);
});

test('le tableau de bord affiche ses graphiques et chaque indicateur ouvre son détail', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/tableau-de-bord');
    await expect(page.locator('canvas[data-graphique]')).toHaveCount(6);
    // Chart.js a bien dessiné (dimensions non nulles), malgré la politique de sécurité de contenu.
    await expect.poll(() => page.locator('canvas').first().evaluate((c: HTMLCanvasElement) => c.height)).toBeGreaterThan(100);
    const engage = (await page.getByTestId('kpi-engage').locator('.valeur').innerText()).replace(' FCFA', '');
    await page.getByTestId('kpi-engage').click();
    await expect(page).toHaveURL(/\/situation/);
    await expect(page.getByTestId('total-engage')).toHaveText(engage);
});

test('les états s\'exportent en Excel et en PDF', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/etats/engagements?exercice_id=tous');
    await expect(page.getByTestId('etat')).toContainText('TOTAL (validé)');
    for (const [bouton, extension] of [['Excel', 'xlsx'], ['PDF', 'pdf']]) {
        const [fichier] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: bouton }).click()]);
        expect(fichier.suggestedFilename()).toMatch(new RegExp(`\\.${extension}$`));
        expect(statSync(await fichier.path()).size).toBeGreaterThan(1000);
    }
});

test('l\'import d\'un fichier erroné n\'écrit rien et détaille les erreurs', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/imports');
    const [modele] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Modèle détaillé' }).click()]);
    const chemin = test.info().outputPath('modele.xlsx');
    await modele.saveAs(chemin);
    const fenetre = await ouvrir(page, 'Téléverser un fichier');
    await choisirOption(page, 'PTBA destinataire', /PTBA-DPSE-2026/);
    await fenetre.getByLabel('Classeur .xlsx (5 Mo)').setInputFiles(chemin);
    await fenetre.getByRole('button', { name: 'Contrôler le fichier' }).click();
    // Le modèle ne reprend pas les activités du PTBA qui portent des dépenses : elles ne peuvent pas être retirées.
    await expect(page.locator('.alert-danger').filter({ hasText: 'absente du fichier' }).first()).toContainText('dépenses y sont rattachées');
    await expect(page.getByTestId('retraits')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Importer dans le PTBA' })).toHaveCount(0);
});

test('le suivi physique enregistre une réalisation', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/suivi-physique');
    await choisirOption(page, 'PTBA (version en vigueur)', /PTBA-DPSE-2026/);
    const fenetre = await ouvrir(page, 'Saisir une réalisation');
    await fenetre.getByLabel('Quantité réalisée').fill('5');
    await fenetre.getByLabel('Commentaire').fill('Session E2E');
    await fenetre.getByRole('button', { name: 'Ajouter' }).click();
    await succes(page, 'Réalisation enregistrée');
});
