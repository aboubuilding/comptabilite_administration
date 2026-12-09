import { action, choisirOption, expect, joindre, ouvrir, profil, succes, test } from './outils';

test('TDR : créé depuis une activité, décaissé sans le dépasser, avec ses barres d\'avancement', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/ptbas');
    await page.getByRole('link', { name: 'PTBA-DPSE-2026', exact: true }).click();

    // Composantes puis activités, avec le budget et l'avancement à chaque niveau.
    const composante = page.getByTestId('niveau-C1');
    await expect(composante.getByTestId('niveau-A1.1')).toBeVisible();
    await expect(composante.locator('.niveau-tete').first().getByTestId('avancement-engage')).toBeVisible();

    await action(page, 'Actions A1.1', 'Ajouter un TDR');
    await page.getByLabel('Intitulé du TDR').fill('Atelier de capitalisation E2E');
    await page.getByLabel('Montant (FCFA)').fill('90 000 000');
    await page.getByLabel('Objectifs').fill('Capitaliser les acquis.');
    await page.getByRole('button', { name: 'Enregistrer le TDR' }).click();
    await expect(page.getByTestId('erreur')).toContainText('Budget de la composante C1 dépassé');
    await page.getByLabel('Montant (FCFA)').fill('1 000 000');
    await page.getByRole('button', { name: 'Enregistrer le TDR' }).click();
    await succes(page, 'TDR TDR-');
    const urlTdr = page.url().split('?')[0];
    const reference = (await page.locator('h1').innerText()).split(' — ')[0].trim();
    await joindre(page, 'tdr');
    const [pdf] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'PDF', exact: true }).click()]);
    expect(pdf.suggestedFilename()).toBe(`${reference}.pdf`);

    // La dépense s'ouvre sur la seule ligne de l'activité du TDR (une par source).
    await page.goto(urlTdr);
    await page.getByRole('link', { name: 'Nouvelle dépense sur ce TDR' }).click();
    const lignes = await page.getByLabel('Ligne budgétaire et source de financement').locator('option').allInnerTexts();
    expect(lignes.filter((l) => l.includes('A1.1')).length).toBeGreaterThan(0);
    expect(lignes.filter((l) => /A1\.2|A2\./.test(l))).toEqual([]);
    await choisirOption(page, 'Ligne budgétaire et source de financement', /A1\.1 .* — ETAT /);
    await page.getByLabel('Objet').fill('Location de salle E2E');
    await choisirOption(page, 'Fournisseur', /Bureautique/);
    await page.getByLabel('Montant *', { exact: true }).fill('1 200 000');
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    // Seul le décaissement est plafonné par le TDR : l'ordonnancement et l'engagement le dépassent sans effet sur les crédits.
    await expect(page.locator('h1')).toContainText('Dépense DEP-');
    const urlDepense = page.url().split('?')[0];
    const saisie = async (rang: number, montant: string) => {
        await page.getByTestId(`saisir-${rang}`).click();
        const fenetre = page.locator('.modal.show');
        await fenetre.getByLabel('Montant *', { exact: true }).fill(montant);
        if (rang === 3) {
            const compte = fenetre.getByLabel('Compte ou caisse');
            await compte.selectOption((await compte.locator('option', { hasText: /BQ1/ }).first().getAttribute('value'))!);
            await fenetre.getByLabel('Mode de paiement').selectOption('virement');
            await fenetre.getByLabel('Référence de la transaction').fill(`VIR-TDR-E2E-${montant}`);
        }
        await fenetre.getByRole('button', { name: 'Enregistrer', exact: true }).click();
        return fenetre;
    };
    await saisie(2, '1200000');
    await succes(page, 'saisie enregistrée');
    await page.goto(urlDepense);
    await expect((await saisie(3, '1200000')).getByRole('alert')).toContainText('Montant du TDR');
    await page.goto(urlDepense);
    await saisie(3, '600000');
    await succes(page, 'saisie enregistrée');

    // La barre « Décaissé » atteint 60 % du TDR.
    await page.goto('/tdrs');
    const carte = page.getByTestId(`tdr-${reference}`);
    await expect(carte.getByTestId('avancement-engage')).toContainText('120,00 %');
    await expect(carte.getByTestId('avancement-mandate')).toContainText('120,00 %');
    await expect(carte.getByTestId('avancement-paye')).toContainText('60,00 %');
    const remplissage = carte.getByTestId('avancement-paye').locator('.barre-paye');
    const piste = carte.getByTestId('avancement-paye').locator('.progress');
    await expect.poll(async () => Math.round((await remplissage.boundingBox())!.width / (await piste.boundingBox())!.width * 100)).toBe(60);

    // Annulation refusée tant qu'une dépense s'appuie sur le TDR.
    await page.goto(urlTdr);
    const fenetre = await ouvrir(page, 'Annuler le TDR');
    await fenetre.getByLabel('Motif d\'annulation').fill('Tentative E2E');
    await fenetre.getByRole('button', { name: 'Confirmer l\'annulation' }).click();
    await expect(page.locator('.modal.show').getByRole('alert')).toContainText('Annulation impossible');
});
