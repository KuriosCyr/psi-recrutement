/// <reference types="node" />
import { expect, test } from '@playwright/test';
import { connecterPersonnel, PERSONNEL, surveiller } from './outils';

test('un membre du comité déclare ses conflits, puis note un dossier', async ({
    page,
}) => {
    const problemes = surveiller(page, 'comite');
    await connecterPersonnel(page, PERSONNEL.comite);

    // L'avis en présélection où ce membre siège.
    await page.goto('/interne/evaluations');
    const ligne = page.locator('li, tr, article').filter({
        hasText: 'Présélection',
    });
    await ligne.first().locator('a[href$="/evaluation"]').first().click();
    await expect(page).toHaveURL(/\/evaluation$/);

    // Déclarations : aucune réponse n'est cochée d'avance.
    const nonConnus = page.getByLabel('Je ne le connais pas');
    const aDeclarer = await nonConnus.count();

    for (let i = 0; i < aDeclarer; i++) {
        await expect(nonConnus.nth(i)).not.toBeChecked();
        await nonConnus.nth(i).check();
    }

    if (aDeclarer) {
        await page
            .getByRole('button', { name: /Enregistrer mes déclarations/ })
            .click();
        await expect(
            page
                .getByRole('link', { name: /Ouvrir et noter|Consulter/ })
                .first(),
        ).toBeVisible({ timeout: 30_000 });
    }

    // Notation du premier dossier à noter.
    await page.getByRole('link', { name: 'Ouvrir et noter' }).first().click();
    await expect(page).toHaveURL(/\/interne\/evaluation\/\d+/);
    const oui = page.getByLabel('Oui, le critère est rempli');

    for (let i = 0; i < (await oui.count()); i++) {
        await oui.nth(i).check();
    }

    const notes = page.locator('input[type="number"]');

    for (let i = 0; i < (await notes.count()); i++) {
        const max = Number((await notes.nth(i).getAttribute('max')) ?? 10);
        await notes.nth(i).fill(String(Math.ceil(max / 2)));
    }

    await page.getByRole('button', { name: 'Enregistrer mes notes' }).click();
    await expect(
        page.getByRole('status').filter({ hasText: /enregistr/i }),
    ).toBeVisible({ timeout: 30_000 });
    await expect(page.getByRole('alert')).toHaveCount(0);

    expect([...problemes]).toEqual([]);
});
