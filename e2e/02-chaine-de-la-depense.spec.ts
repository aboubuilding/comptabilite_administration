import { choisirOption, expect, imputer, joindre, ouvrir, profil, suivant, succes, terminerDepense, test } from './outils';
import type { Locator, Page } from '@playwright/test';

/** Lance une dépense : la première saisie est celle de la première phase du circuit (ordonnancement par défaut). */
async function lancer(page: Page, montant: string, objet: string): Promise<void> {
    await page.goto('/depenses/creer');
    await expect(page.getByTestId('circuit-applique')).toContainText('Seul le décaissement consomme les crédits');
    await imputer(page, 'A1.1', { ETAT: montant });
    await suivant(page);
    await page.getByLabel('Objet').fill(objet);
    await choisirOption(page, 'Fournisseur', /Bureautique/);
    await terminerDepense(page);
}

/** Ouvre la fenêtre de saisie d'une phase (par son rang dans le circuit). */
async function saisir(page: Page, rang: number): Promise<Locator> {
    await page.getByTestId(`saisir-${rang}`).click();
    const fenetre = page.locator('.modal.show');
    await expect(fenetre).toBeVisible();
    return fenetre;
}

async function payer(page: Page, montant: string, transaction: string): Promise<void> {
    const fenetre = await saisir(page, 3);
    await fenetre.getByLabel('Montant *', { exact: true }).fill(montant);
    const compte = fenetre.getByLabel('Compte ou caisse');
    await compte.selectOption((await compte.locator('option', { hasText: /BQ1/ }).first().getAttribute('value'))!);
    await fenetre.getByLabel('Mode de paiement').selectOption('virement');
    await fenetre.getByLabel('Référence de la transaction').fill(transaction);
    await fenetre.getByRole('button', { name: 'Enregistrer', exact: true }).click();
}

const ligneSaisie = (page: Page, phase: string, nature: string) =>
    page.getByTestId('evenements').locator('tbody tr').filter({ hasText: phase }).filter({ hasText: nature });

test('une première saisie au-delà du disponible est refusée et la saisie reste à l\'écran', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/depenses/creer');
    await imputer(page, 'A1.1', { ETAT: '50 000 000' });
    await expect(page.getByTestId('sources-A1.1').getByText('Dépasse le disponible').filter({ visible: true })).toHaveCount(1);
    await suivant(page);
    // L'assistant reste à l'étape de l'imputation, la saisie est conservée.
    await expect(page.getByRole('alert').filter({ hasText: 'dépasse son disponible' })).toBeVisible();
    await expect(page.getByTestId('part-A1.1-ETAT')).toHaveValue('50 000 000');
    await expect(page.getByLabel('Objet')).toBeHidden();
    await page.goto('/depenses');
    await expect(page.getByTestId('liste-depenses')).not.toContainText('Dépense excessive E2E');
});

test('dépense ventilée : un montant par source, un organigramme, une saisie de phase répartie', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await page.goto('/depenses/creer');
    await page.locator('[data-ptba]').selectOption((await page.locator('[data-ptba] option', { hasText: /PTBA-DPSE-2026/ }).getAttribute('value'))!);
    await page.getByTestId('activite-A1.1').check();
    const sources = (await page.getByTestId('sources-A1.1').locator('tbody tr td:first-child strong').allInnerTexts()).slice(0, 2);
    expect(sources).toHaveLength(2);
    await imputer(page, 'A1.1', { [sources[0]]: '300 000', [sources[1]]: '200 000' });
    await expect(page.getByTestId('total-pris')).toHaveText('500 000 FCFA');
    await page.screenshot({ path: 'test-results/captures/assistant-imputation.png', fullPage: true });
    await suivant(page);
    await page.getByLabel('Objet').fill('Atelier cofinancé E2E');
    await suivant(page);
    await suivant(page);
    await expect(page.getByTestId('recapitulatif')).toContainText(`Pris sur ${sources[0]}`);
    await expect(page.getByTestId('recapitulatif')).toContainText('500 000 FCFA');
    await page.getByRole('button', { name: 'Enregistrer la dépense' }).click();

    await expect(page.locator('h1')).toContainText('Dépense DEP-');
    await expect(page.getByTestId('organigramme').locator('.node')).toHaveCount(3);
    await expect(page.getByTestId(`source-${sources[0]}`)).toContainText('300 000');
    await expect(page.getByTestId(`source-${sources[1]}`)).toContainText('200 000');
    await page.screenshot({ path: 'test-results/captures/depense-organigramme.png', fullPage: true });

    // Un clic sur la phase suivante ouvre sa saisie, répartie par source.
    await page.getByTestId('organigramme').locator('.node').filter({ hasText: 'Engagement' }).click();
    const fenetre = page.locator('.modal.show');
    await fenetre.getByLabel(`Montant — source ${sources[0]}`).fill('300000');
    await fenetre.getByLabel(`Montant — source ${sources[1]}`).fill('200001');
    await fenetre.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await expect(fenetre.getByRole('alert').first()).toContainText(`source ${sources[1]}`);
    await fenetre.getByLabel(`Montant — source ${sources[1]}`).fill('200000');
    await fenetre.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await succes(page, 'saisie enregistrée');
    await expect(page.getByTestId('phase-2')).toContainText('500 000');
});

test('chaîne complète sans validation : ordonnancement, engagement, décaissement, plafonds, annulation et parcours', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');

    // 1. Lancement : l'ordonnancement compte dès son enregistrement, aucune validation n'est proposée.
    await lancer(page, '1 500 000', 'Supports de formation E2E');
    await expect(page.locator('h1')).toContainText('Dépense DEP-');
    const reference = (await page.locator('h1').innerText()).replace('Dépense ', '').trim();
    const url = page.url().split('?')[0];
    await expect(page.getByTestId('phase-1')).toContainText('1 500 000');
    await expect(page.getByRole('button', { name: 'Valider' })).toHaveCount(0);
    await joindre(page, 'justificatif');

    // 2. Engagement du montant ordonnancé ; la phase est alors entièrement couverte.
    let fenetre = await saisir(page, 2);
    await fenetre.getByLabel('Montant *', { exact: true }).fill('1500000');
    await fenetre.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await succes(page, 'saisie enregistrée');
    await page.goto(url);
    await expect(page.getByTestId('phase-2')).toContainText('1 500 000');
    await expect(page.getByTestId('saisir-2')).toHaveCount(0);

    // 3. Décaissement partiel ; le reste ne se dépasse pas et une transaction ne sert qu'une fois.
    await payer(page, '1 000 000', 'VIR-E2E-0001');
    await succes(page, 'saisie enregistrée');
    await page.goto(url);
    await expect(page.getByTestId('phase-3')).toContainText('500 000');
    await payer(page, '500001', 'VIR-E2E-0002');
    await expect(page.locator('.modal.show').getByRole('alert')).toContainText('dépasseraient');
    await page.goto(url);
    await payer(page, '500000', 'VIR-E2E-0001');
    await expect(page.locator('.modal.show').getByRole('alert')).toContainText('déjà utilisée');

    // 4. Parcours reconstitué.
    const admin = await profil(browser, 'admin@demo.test');
    await admin.goto('/audit/parcours?q=VIR-E2E-0001');
    await admin.getByRole('link', { name: reference }).click();
    await expect(admin.getByTestId('chemin')).toContainText('PTBA-DPSE-2026');
    await expect(admin.getByTestId('chemin')).toContainText('A1.1');
    await expect(admin.getByTestId('chaine').locator('tbody tr')).toHaveCount(3);
    await expect(admin.getByTestId('journal')).toContainText(/cr[ée]ation/i);

    // 5. Annulation motivée, de l'aval vers l'amont ; rien n'est effacé.
    await page.goto(url);
    const engagement = ligneSaisie(page, 'Engagement', 'Réalisation');
    await engagement.getByRole('button', { name: 'Annuler' }).click();
    fenetre = page.locator('.modal.show');
    await fenetre.getByLabel('Motif d\'annulation').fill('Tentative E2E');
    await fenetre.getByRole('button', { name: 'Confirmer l\'annulation' }).click();
    await expect(fenetre.getByRole('alert')).toContainText('dépasseraient');

    await page.goto(url);
    await ligneSaisie(page, 'Décaissement', 'Réalisation').getByRole('button', { name: 'Annuler' }).click();
    fenetre = page.locator('.modal.show');
    await fenetre.getByLabel('Motif d\'annulation').fill('Virement rejeté E2E');
    await fenetre.getByRole('button', { name: 'Confirmer l\'annulation' }).click();
    await succes(page, 'Annulation enregistrée');
    await page.goto(url);
    await expect(ligneSaisie(page, 'Décaissement', 'Annulation')).toContainText('Virement rejeté E2E');
    await expect(ligneSaisie(page, 'Décaissement', 'Réalisation')).toContainText('1 000 000');
    await expect(page.getByTestId('phase-3')).toContainText('0');
});

test('une rectification datée et motivée ramène la saisie à son nouveau montant', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await lancer(page, '400000', 'Reliquat E2E');
    await expect(page.locator('h1')).toContainText('Dépense DEP-');
    const fenetre = await ouvrir(page, 'Rectifier');
    await fenetre.getByLabel('Nouveau montant (FCFA)').fill('250000');
    await fenetre.getByLabel('Motif').fill('Prestation réduite');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await succes(page, 'Rectification enregistrée');
    await page.reload();
    await expect(page.getByTestId('phase-1')).toContainText('250 000');
    await expect(ligneSaisie(page, 'Ordonnancement', 'Rectification')).toContainText('Prestation réduite');
});
