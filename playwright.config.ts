/// <reference types="node" />
import { defineConfig, devices } from '@playwright/test';

/**
 * Tests de bout en bout dans un vrai navigateur (Chromium).
 *
 * Ils tournent sur une base à part (E2E_DB, par défaut psi_recrutement_e2e), rechargée avec la
 * démonstration avant chaque lancement, et sur un serveur PHP lancé pour l'occasion, sans envoi
 * d'e-mail (MAIL_MAILER=log). La base du site n'est jamais touchée.
 *
 *   npm run e2e                     tout (recharge la base : environ 3 minutes de plus)
 *   E2E_SKIP_RESET=1 npm run e2e    sans recharger la base
 *   E2E_CHANNEL=chrome npm run e2e  avec le Google Chrome du poste (sans « npx playwright install »)
 */
const port = Number(process.env.E2E_PORT ?? 8010);
const baseURL = `http://127.0.0.1:${port}`;

export const e2eEnv = {
    DB_DATABASE: process.env.E2E_DB ?? 'psi_recrutement_e2e',
    APP_URL: baseURL,
    APP_ENV: 'local',
    MAIL_MAILER: 'log',
    MAIL_ALWAYS_TO: '',
    QUEUE_CONNECTION: 'sync',
};

export default defineConfig({
    testDir: './tests/e2e',
    globalSetup: './tests/e2e/global-setup.ts',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 5 * 60 * 1000,
    expect: { timeout: 10_000 },
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        baseURL,
        locale: 'fr-FR',
        timezoneId: 'Africa/Porto-Novo',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            // E2E_CHANNEL=chrome : utilise le Google Chrome du poste plutôt que le Chromium de Playwright.
            use: {
                ...devices['Desktop Chrome'],
                channel: process.env.E2E_CHANNEL || undefined,
            },
        },
    ],
    webServer: {
        // Le routeur de Laravel cherche index.php dans le dossier courant : le serveur part de public/.
        command: `php -S 127.0.0.1:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: 'public',
        url: `${baseURL}/`,
        reuseExistingServer: true,
        timeout: 60_000,
        stdout: 'ignore',
        stderr: 'ignore',
        env: e2eEnv,
    },
});
