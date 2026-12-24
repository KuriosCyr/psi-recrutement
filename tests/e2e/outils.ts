/// <reference types="node" />
import type { Page } from '@playwright/test';
import { expect } from '@playwright/test';

export const MOT_DE_PASSE = 'password';

/** Comptes de la démonstration (README, section 4). */
export const PERSONNEL = {
    admin: 'admin@psi-benin.test',
    drh: 'drh@psi-benin.test',
    rh: 'rh@psi-benin.test',
    manager: 'manager@psi-benin.test',
    comite: 'comite@psi-benin.test',
} as const;

export const CANDIDAT = 'candidat@exemple.bj';

export async function connecterPersonnel(
    page: Page,
    email: string,
): Promise<void> {
    await page.goto('/interne/login');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(MOT_DE_PASSE);
    await page.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/interne(?!\/login)/, { timeout: 60_000 });
}

export async function connecterCandidat(
    page: Page,
    email = CANDIDAT,
): Promise<void> {
    await page.goto('/candidat/connexion');
    await page.locator('#email').fill(email);
    await page.locator('#password').fill(MOT_DE_PASSE);
    await page.getByRole('button', { name: 'Se connecter' }).click();
    await expect(page).toHaveURL(/\/candidat(?!\/connexion)/, {
        timeout: 60_000,
    });
}

/**
 * Relève, pendant toute la durée d'un test, les erreurs JavaScript et les réponses en erreur.
 * Chaque problème ajouté à la liste est aussi écrit tout de suite : un test arrêté en route n'en
 * perd aucun.
 */
export function surveiller(page: Page, contexte = ''): string[] {
    const problemes: string[] = [];
    const ajouter = problemes.push.bind(problemes);
    problemes.push = (...items: string[]) => {
        items.forEach((t) => console.log(`PROBLÈME [${contexte}] ${t}`));

        return ajouter(...items);
    };
    page.on('pageerror', (e) =>
        problemes.push(`JS ${page.url()} : ${e.message}`),
    );
    page.on('console', (m) => {
        if (m.type() === 'error') {
            problemes.push(`console ${page.url()} : ${m.text()}`);
        }
    });
    page.on('response', (r) => {
        if (r.status() >= 500) {
            problemes.push(`HTTP ${r.status()} ${r.url()}`);
        }
    });

    return problemes;
}
