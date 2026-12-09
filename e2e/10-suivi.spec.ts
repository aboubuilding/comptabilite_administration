import { expect, profil, test } from './outils';

/* Lot 7 : suivi par activité et source, consolidation, détail au clic, graphiques cliquables. */

const nombre = (t: string) => t.replace(/[^\d-]/g, '');

test('chaque montant de la situation ouvre le détail dont le total est ce montant', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/situation?exercice_id=tous');
    for (const mesure of ['credit', 'engage', 'mandate', 'paye']) {
        await page.goto('/situation?exercice_id=tous');
        const total = (await page.getByTestId(`total-${mesure}`).innerText()).trim();
        await page.getByTestId(`total-${mesure}`).getByRole('link').click();
        await expect(page).toHaveURL(/situation\/detail\?/);
        await expect(page.getByTestId('detail-total')).toHaveText(total);
    }
    // Le détail d'un décaissé liste les saisies avec leur dépense, et redescend à la fiche.
    await page.goto('/situation?exercice_id=tous');
    await page.getByTestId('total-paye').getByRole('link').click();
    await expect(page.getByTestId('detail-evenements')).toContainText('Décaissement');
    await expect(page.getByTestId('detail-evenements').getByRole('link').first()).toHaveAttribute('href', /\/depenses\/\d+/);
});

test('le suivi par activité et source totalise comme la situation, et l\'arbre se replie', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/situation?exercice_id=tous');
    const paye = nombre(await page.getByTestId('total-paye').innerText());
    await page.getByRole('link', { name: 'Activités et sources' }).click();
    await expect(page.getByTestId('croise')).toBeVisible();
    expect(nombre(await page.getByTestId('total-paye').innerText())).toBe(paye);

    await page.getByRole('link', { name: 'Consolidation' }).click();
    const arbre = page.getByTestId('consolidation');
    expect(nombre(await page.getByTestId('total-paye').innerText())).toBe(paye);
    const sousNiveaux = arbre.locator('tr[data-parent]');
    expect(await sousNiveaux.count()).toBeGreaterThan(0);
    await expect(sousNiveaux.first()).toBeVisible();
    await arbre.locator('[data-bascule]').first().click();
    await expect(sousNiveaux.first()).toBeHidden();
    await arbre.locator('[data-bascule]').first().click();
    await expect(sousNiveaux.first()).toBeVisible();
    // Excel de la consolidation.
    const [fichier] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Excel' }).click()]);
    expect(fichier.suggestedFilename()).toMatch(/\.xlsx$/);
});

test('les graphiques du tableau de bord portent un lien par segment', async ({ browser }) => {
    const page = await profil(browser, 'directeur@demo.test');
    await page.goto('/tableau-de-bord?exercice_id=tous');
    const liens = await page.locator('canvas[data-graphique]').evaluateAll((cs) => cs.map((c) => JSON.parse((c as HTMLElement).dataset.graphique!)).map((g) => (g.liens?.length ?? 0) + (g.liensSeries?.length ?? 0)));
    expect(liens.filter((n) => n > 0).length).toBeGreaterThanOrEqual(4);
    // Un clic sur un segment du camembert des sources ouvre la situation filtrée sur cette source.
    const camembert = page.locator('canvas[data-graphique*="Répartition"], canvas[aria-label="Répartition par source"]');
    await camembert.scrollIntoViewIfNeeded();
    const boite = (await camembert.boundingBox())!;
    // Anneau du camembert : légende en bas (≈ 40 px), rayon moyen de l'anneau ≈ 75 % du rayon extérieur, à trois heures.
    const rayon = Math.min(boite.width, boite.height - 40) / 2;
    await page.mouse.click(boite.x + boite.width / 2 + 0.75 * rayon, boite.y + (boite.height - 40) / 2);
    await expect(page).toHaveURL(/\/situation\?.*source_id=\d+/);
});
