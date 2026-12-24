/// <reference types="node" />
import type { Page } from '@playwright/test';
import { expect, test } from '@playwright/test';
import {
    connecterCandidat,
    connecterPersonnel,
    PERSONNEL,
    surveiller,
} from './outils';

/**
 * Pour chaque rôle, ouvre toutes les pages accessibles en suivant les liens, à partir de sa page
 * d'accueil. Échoue sur une erreur serveur, une erreur JavaScript, un lien qui mène à une erreur.
 * Avec AUDIT_DIR=dossier, garde une capture de chaque page.
 */
const MAX_PAGES = 150;
/** Pages ouvertes au plus par type d'écran (même adresse, identifiants mis à part). */
const PAR_ECRAN = 3;
const IGNORER =
    /deconnexion|logout|\.pdf|\/pdf\b|export|telecharger|fichiers?\/|\/documents\/|emargement|mailto:|tel:|wa\.me|linkedin|sitemap/i;

async function parcourir(
    page: Page,
    depart: string,
    role: string,
): Promise<string[]> {
    const problemes = surveiller(page, role);
    const origine = new URL(page.url()).origin;
    const vus = new Set<string>();
    const parEcran = new Map<string, number>();
    const file = [depart];
    const ecran = (href: string) => {
        const u = new URL(href);

        return u.pathname.replace(/\/\d+(?=\/|$)/g, '/{id}');
    };

    while (file.length && vus.size < MAX_PAGES) {
        const url = file.shift()!;

        if (vus.has(url) || (parEcran.get(ecran(url)) ?? 0) >= PAR_ECRAN) {
            continue;
        }

        vus.add(url);
        parEcran.set(ecran(url), (parEcran.get(ecran(url)) ?? 0) + 1);

        const reponse = await page.goto(url);
        const statut = reponse?.status() ?? 0;

        if (statut >= 400) {
            problemes.push(`HTTP ${statut} en ouvrant ${url}`);
            continue;
        }

        await page.waitForLoadState('networkidle');

        if (!(await page.locator('#app > *').count())) {
            problemes.push(`Page sans l'application (erreur PHP ?) : ${url}`);
            continue;
        }

        if (process.env.AUDIT_DIR) {
            const nom =
                new URL(page.url()).pathname.replace(/\W+/g, '_') || '_';
            await page.screenshot({
                path: `${process.env.AUDIT_DIR}/${role}/${nom}.png`,
                fullPage: true,
            });
        }

        const liens = await page
            .locator('a[href]')
            .evaluateAll((as) => as.map((a) => (a as HTMLAnchorElement).href));

        for (const lien of liens) {
            const u = new URL(lien);
            u.hash = '';

            if (
                u.origin === origine &&
                !IGNORER.test(u.href) &&
                !vus.has(u.href)
            ) {
                file.push(u.href);
            }
        }
    }

    return problemes;
}

test.describe('Parcours de toutes les pages', () => {
    test.describe.configure({ timeout: 20 * 60 * 1000 });

    test('visiteur', async ({ page }) => {
        await page.goto('/');
        expect([...(await parcourir(page, page.url(), 'visiteur'))]).toEqual(
            [],
        );
    });

    test('candidat', async ({ page }) => {
        await connecterCandidat(page);
        expect([...(await parcourir(page, page.url(), 'candidat'))]).toEqual(
            [],
        );
    });

    for (const [role, email] of Object.entries(PERSONNEL)) {
        test(role, async ({ page }) => {
            await connecterPersonnel(page, email);
            expect([...(await parcourir(page, page.url(), role))]).toEqual([]);
        });
    }
});
