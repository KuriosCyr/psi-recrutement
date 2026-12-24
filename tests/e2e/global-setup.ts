/// <reference types="node" />
import { execSync } from 'node:child_process';
import { e2eEnv } from '../../playwright.config';

/** Recharge la démonstration dans la base des tests de bout en bout, jamais dans une autre. */
export default function globalSetup(): void {
    if (process.env.E2E_SKIP_RESET === '1') {
        return;
    }

    if (!/_e2e$/.test(e2eEnv.DB_DATABASE)) {
        throw new Error(
            `Base « ${e2eEnv.DB_DATABASE} » refusée : son nom doit finir par _e2e, car elle est effacée à chaque lancement.`,
        );
    }

    execSync('php artisan migrate:fresh --seed --force', {
        stdio: 'inherit',
        env: { ...process.env, ...e2eEnv },
    });
}
