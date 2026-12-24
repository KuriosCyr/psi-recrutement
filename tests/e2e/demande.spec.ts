/// <reference types="node" />
import { expect, test } from '@playwright/test';
import { connecterPersonnel, PERSONNEL, surveiller } from './outils';

test('une demande va du manager au DRH, puis devient un avis', async ({
    browser,
}) => {
    const titre = `Analyste de données ${Date.now()}`;

    // 1. Le manager rédige et soumet la demande.
    const manager = await (await browser.newContext()).newPage();
    const problemes = surveiller(manager, 'manager');
    await connecterPersonnel(manager, PERSONNEL.manager);
    await manager.goto('/interne/demandes/create');
    await manager.locator('#title').fill(titre);
    await manager.locator('#department_id').selectOption({ index: 1 });
    await manager.locator('#location').fill('Cotonou');
    await manager.locator('#contract_type').selectOption({ index: 1 });
    await manager.locator('#positions_count').fill('1');
    await manager.locator('#budget_line').fill('Projet Paludisme 2027');
    await manager
        .locator('#justification')
        .fill('Renfort pour le traitement des données des enquêtes.');
    await manager
        .getByRole('button', { name: 'Enregistrer le brouillon' })
        .click();
    await expect(manager.locator('h1')).toContainText(titre, {
        timeout: 30_000,
    });
    await manager.getByRole('button', { name: 'Soumettre au DRH' }).click();
    await expect(manager.getByText('Soumise', { exact: true })).toBeVisible({
        timeout: 30_000,
    });
    const adresse = manager.url();

    // 2. Le DRH la trouve sur son tableau de bord et la valide.
    const drh = await (await browser.newContext()).newPage();
    const problemesDrh = surveiller(drh, 'drh');
    await connecterPersonnel(drh, PERSONNEL.drh);
    await drh.goto('/interne/tableau-de-bord');
    await drh.getByRole('link', { name: titre }).click();
    await drh.getByRole('button', { name: 'Valider la demande' }).click();
    await expect(drh.getByText('Validée', { exact: true })).toBeVisible({
        timeout: 30_000,
    });

    // 3. Le RH la transforme en avis de recrutement (brouillon).
    const rh = await (await browser.newContext()).newPage();
    const problemesRh = surveiller(rh, 'rh');
    await connecterPersonnel(rh, PERSONNEL.rh);
    await rh.goto(adresse);
    await rh
        .getByRole('button', { name: 'Transformer en avis de recrutement' })
        .click();
    // L'avis naît en brouillon, prérempli à partir de la demande.
    await expect(rh).toHaveURL(/\/interne\/avis\/\d+/, { timeout: 30_000 });
    await expect(rh.locator('#title')).toHaveValue(titre);

    expect([...problemes, ...problemesDrh, ...problemesRh]).toEqual([]);
});
