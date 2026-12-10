import { defineConfig, devices } from '@playwright/test';
import base from './playwright.config';

/**
 * Génération du guide de l'administrateur (PDF avec captures).
 * Même base E2E (données DÉMO) et même serveur que les tests ; lancer : npm run guide:pdf
 */
export default defineConfig({
    ...base,
    testDir: './e2e/guide',
    testIgnore: [],
    timeout: 600_000,
    reporter: [['list']],
    use: { ...base.use, viewport: { width: 1360, height: 820 }, screenshot: 'off', trace: 'off' },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'], viewport: { width: 1360, height: 820 } } }],
});
