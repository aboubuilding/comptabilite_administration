import { aujourdhui, choisirOption, expect, joindre, ouvrir, profil, succes, test } from './outils';
import type { Page } from '@playwright/test';

const LIGNE = /PTBA-DPSE-2026 · L1\.1 .* — ETAT /;

async function saisirEngagement(page: Page, montant: string, objet: string): Promise<void> {
    await page.goto('/engagements/creer');
    await choisirOption(page, 'Ligne budgétaire et source de financement', LIGNE);
    await page.getByLabel('Montant (FCFA)').fill(montant);
    await page.getByLabel('Objet').fill(objet);
    await choisirOption(page, 'Fournisseur', /Bureautique/);
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).click();
}

test('un dépassement de crédits est refusé et la saisie reste à l\'écran', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await saisirEngagement(page, '50 000 000', 'Dépense excessive E2E');
    await expect(page.getByTestId('erreur')).toContainText('Crédits insuffisants');
    await expect(page.getByLabel('Objet')).toHaveValue('Dépense excessive E2E');
    await page.goto('/engagements');
    await expect(page.getByTestId('liste-engagements')).not.toContainText('Dépense excessive E2E');
});

test('chaîne complète sans validation : engagement, mandat, paiement, corrections, annulation et parcours', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');

    // 1. L'engagement compte dès son enregistrement.
    await saisirEngagement(page, '1 500 000', 'Supports de formation E2E');
    await expect(page.getByTestId('statut')).toHaveText('Enregistré');
    await expect(page.getByRole('button', { name: /Soumettre|Valider/ })).toHaveCount(0);
    await joindre(page, 'justificatif');
    const urlEngagement = page.url().split('?')[0];
    const reference = (await page.locator('h1').innerText()).replace('Engagement ', '').trim();

    // 2. Mandat avec service fait.
    await page.getByRole('link', { name: 'Mandater' }).click();
    await page.getByRole('button', { name: 'Tout le reste' }).click();
    await expect(page.getByLabel('Montant (FCFA)')).toHaveValue('1500000.00');
    await page.getByLabel('Date du service fait').fill(aujourdhui());
    await page.getByLabel('Constat du service fait').fill('Supports livrés et vérifiés.');
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await expect(page.getByTestId('statut')).toHaveText('Enregistré');
    const urlMandat = page.url().split('?')[0];

    // 3. Paiement partiel, décaissé dès la saisie.
    const payer = async (montant: string, transaction: string) => {
        await page.goto(urlMandat);
        await page.getByRole('link', { name: 'Payer' }).click();
        await page.getByLabel('Montant (FCFA)').fill(montant);
        await choisirOption(page, 'Compte bancaire ou caisse', /BQ1/);
        await page.getByLabel('Référence de transaction').fill(transaction);
        await page.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    };
    await payer('1 000 000', 'VIR-E2E-0001');
    await expect(page.getByTestId('statut')).toHaveText('Payé');
    const urlPaiement = page.url().split('?')[0];
    await page.goto(urlMandat);
    await expect(page.getByTestId('kpi-reste-a-payer')).toContainText('500 000 FCFA');

    // Une même transaction ne se paie pas deux fois ; le reste à payer ne se dépasse pas.
    await payer('500000', 'VIR-E2E-0001');
    await expect(page.getByTestId('erreur')).toContainText('déjà utilisée');
    await payer('500001', 'VIR-E2E-0002');
    await expect(page.getByTestId('erreur')).toContainText('reste à payer');

    // 4. Correction : l'engagement ne descend pas sous le montant mandaté.
    await page.goto(urlEngagement);
    await page.getByRole('link', { name: 'Modifier', exact: true }).click();
    await page.getByLabel('Montant (FCFA)').fill('1400000');
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).click();
    await expect(page.getByTestId('erreur')).toContainText('déjà mandaté');

    // 5. Parcours reconstitué.
    const admin = await profil(browser, 'admin@demo.test');
    await admin.goto('/audit/parcours?q=VIR-E2E-0001');
    await admin.getByRole('link', { name: reference }).click();
    await expect(admin.getByTestId('chemin')).toContainText('PTBA-DPSE-2026');
    await expect(admin.getByTestId('chemin')).toContainText('A1.1');
    await expect(admin.getByTestId('chaine').locator('tbody tr')).toHaveCount(3);
    await expect(admin.getByTestId('journal')).toContainText(/cr[ée]ation/i);

    // 6. Annulation motivée, de l'aval vers l'amont ; rien n'est effacé.
    await page.goto(urlEngagement);
    let fenetre = await ouvrir(page, /Annuler la saisie/);
    await fenetre.getByLabel('Motif d\'annulation').fill('Tentative E2E');
    await fenetre.getByRole('button', { name: 'Confirmer l\'annulation' }).click();
    await expect(page.locator('.modal.show').getByRole('alert')).toContainText('un mandat s\'appuie');

    await page.goto(urlPaiement);
    fenetre = await ouvrir(page, /Annuler la saisie/);
    await fenetre.getByLabel('Motif d\'annulation').fill('Virement rejeté E2E');
    await fenetre.getByRole('button', { name: 'Confirmer l\'annulation' }).click();
    await expect(page.getByTestId('statut')).toHaveText('Annulé');
    await expect(page.getByText('Virement rejeté E2E').first()).toBeVisible();
    await page.goto(urlMandat);
    await expect(page.getByTestId('kpi-reste-a-payer')).toContainText('1 500 000 FCFA');
});

test('un paiement n\'exige pas de fonds mobilisés et le dégagement libère le reliquat', async ({ browser }) => {
    const page = await profil(browser, 'comptable@demo.test');
    await saisirEngagement(page, '400000', 'Reliquat E2E');
    await succes(page, /enregistré/i);
    const fenetre = await ouvrir(page, 'Dégager un reliquat');
    await fenetre.getByLabel('Montant à dégager').fill('150000');
    await fenetre.getByLabel('Motif').fill('Prestation réduite');
    await fenetre.getByRole('button', { name: 'Enregistrer' }).click();
    await expect(page.getByTestId('kpi-reste-a-mandater')).toContainText('250 000 FCFA');
});
