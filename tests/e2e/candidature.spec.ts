/// <reference types="node" />
import { expect, test } from '@playwright/test';
import { surveiller } from './outils';

/** Un PDF minimal, reconnu comme tel par le serveur. */
const CV = {
    name: 'cv-essai.pdf',
    mimeType: 'application/pdf',
    buffer: Buffer.from(
        '%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n',
        'utf8',
    ),
};

test('un visiteur postule sans compte et suit son dossier', async ({
    page,
}) => {
    const problemes = surveiller(page, 'candidature');
    const email = `essai.${Date.now()}@exemple.bj`;

    await page.goto('/');
    await page.locator('.ligne-avis a').first().click();
    await expect(page.locator('h1')).toBeVisible();
    await page
        .getByRole('link', { name: 'Postuler à cet avis' })
        .first()
        .click();
    await expect(page).toHaveURL(/\/postuler$/);

    await page.locator('#first_name').fill('Essai');
    await page.locator('#last_name').fill('Bout-en-bout');
    await page.locator('#email').fill(email);
    await page.locator('#phone').fill('+229 01 97 00 00 01');
    await page.locator('#city').fill('Cotonou');

    // Rien ne part sans CV : le bouton reste inactif.
    const envoyer = page.getByRole('button', {
        name: 'Envoyer ma candidature',
    });
    await expect(envoyer).toBeDisabled();

    await page.locator('input[type="file"]').first().setInputFiles(CV);
    await expect(envoyer).toBeEnabled({ timeout: 30_000 });

    // Questions propres à l'avis : une réponse à chacune.
    const questions = page.locator('section[aria-labelledby="s-questions"]');

    if (await questions.count()) {
        for (const champ of await questions.locator('textarea').all()) {
            await champ.fill('Réponse donnée pendant le test de bout en bout.');
        }

        for (const liste of await questions.locator('select').all()) {
            await liste.selectOption({ index: 1 });
        }

        for (const fichier of await questions
            .locator('input[type="file"]')
            .all()) {
            await fichier.setInputFiles({ ...CV, name: 'piece.pdf' });
        }

        await expect(envoyer).toBeEnabled({ timeout: 30_000 });
    }

    await page
        .getByRole('checkbox', { name: /J'accepte que PSI Bénin/ })
        .check();
    await envoyer.click();

    await expect(page).toHaveURL(/\/suivi\//, { timeout: 60_000 });
    await expect(
        page.getByText('Votre candidature est bien envoyée'),
    ).toBeVisible();
    await expect(page.getByText(/Numéro de dossier : C-/)).toBeVisible();

    expect([...problemes]).toEqual([]);
});

test('une candidature incomplète ramène le candidat au résumé des erreurs', async ({
    page,
}) => {
    await page.goto('/');
    await page.locator('.ligne-avis a').first().click();
    await page
        .getByRole('link', { name: 'Postuler à cet avis' })
        .first()
        .click();
    await expect(page.locator('#first_name')).toBeVisible();
    const questions = page.locator('section[aria-labelledby="s-questions"]');
    test.skip(
        !(await questions
            .locator('select[required], textarea[required]')
            .count()),
        "Cet avis n'a pas de question obligatoire.",
    );

    await page.locator('#first_name').fill('Essai');
    await page.locator('#last_name').fill('Incomplet');
    await page.locator('#email').fill(`incomplet.${Date.now()}@exemple.bj`);
    await page.locator('#phone').fill('+229 01 97 00 00 02');
    await page.locator('#city').fill('Parakou');
    await page.locator('input[type="file"]').first().setInputFiles(CV);
    const envoyer = page.getByRole('button', {
        name: 'Envoyer ma candidature',
    });
    await expect(envoyer).toBeEnabled({ timeout: 30_000 });
    await page
        .getByRole('checkbox', { name: /J'accepte que PSI Bénin/ })
        .check();
    await envoyer.click();

    const resume = page.locator('#erreurs');
    await expect(resume).toBeFocused({ timeout: 30_000 });
    await expect(resume).toBeInViewport();
    await expect(page).toHaveURL(/\/postuler$/);
});
