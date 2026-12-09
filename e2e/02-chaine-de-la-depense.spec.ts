import { choisirOption, expect, joindre, ouvrir, profil, succes, test } from './outils';
import type { Locator, Page } from '@playwright/test';

const LIGNE = /PTBA-DPSE-2026 · A1\.1 .* — ETAT /;

/** Lance une dépense : la première saisie est celle de la première phase du circuit (ordonnancement par défaut). */
async function lancer(page: Page, montant: string, objet: string): Promise<void> {
    await page.goto('/depenses/creer');
    await expect(page.getByTestId('circuit-applique')).toContainText('Seul le décaissement consomme les crédits');
    await choisirOption(page, 'Ligne budgétaire et source de financement', LIGNE);
    await page.getByLabel('Objet').fill(objet);
    await choisirOption(page, 'Fournisseur', /Bureautique/);
    await page.getByLabel('Montant *', { exact: true }).fill(montant);
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).click();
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
    await lancer(page, '50 000 000', 'Dépense excessive E2E');
    await expect(page.getByRole('alert').filter({ hasText: 'Crédits insuffisants' })).toBeVisible();
    await expect(page.getByLabel('Objet')).toHaveValue('Dépense excessive E2E');
    await page.goto('/depenses');
    await expect(page.getByTestId('liste-depenses')).not.toContainText('Dépense excessive E2E');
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
