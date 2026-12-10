import { defineConfig, devices } from '@playwright/test';

/**
 * Tests de bout en bout.
 * - Base MySQL dédiée « gestion_ptba_e2e » (.env.e2e), recréée avec les données DÉMO à chaque exécution.
 * - Serveur Laravel sur http://127.0.0.1:8099 (port réservé, jamais réutilisé).
 * - Serveur PHP intégré mono-processus sous Windows : exécution séquentielle.
 */
const PORT = 8099;

export default defineConfig({
    testDir: './e2e',
    testIgnore: '**/guide/**',
    globalSetup: './e2e/global-setup.ts',
    fullyParallel: false,
    workers: 1,
    timeout: 90_000,
    expect: { timeout: 10_000 },
    reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
    use: {
        baseURL: `http://127.0.0.1:${PORT}`,
        locale: 'fr-FR',
        timezoneId: 'Africa/Lome',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        actionTimeout: 15_000,
    },
    projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
    webServer: {
        command: `"${process.env.PHP_BIN ?? 'C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'}" artisan serve --env=e2e --host=127.0.0.1 --port=${PORT}`,
        url: `http://127.0.0.1:${PORT}/connexion`,
        reuseExistingServer: false,
        timeout: 120_000,
        env: { APP_ENV: 'e2e' },
        stdout: 'ignore',
        stderr: 'pipe',
    },
});
