import { expect, test } from '@playwright/test';
import { execFileSync, spawnSync } from 'node:child_process';
import { writeFileSync, readFileSync } from 'node:fs';
import mnist from 'mnist';

async function openImport(page, name) {
    await page.goto('/superadmin');
    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    const _token = await page.locator('input[name="_token"]').first().inputValue();
    const create = async (path, fields) => {
        const response = await page.request.post(path, { form: { _token, ...fields }, maxRedirects: 0, headers: { Accept: 'application/json' } });
        expect(response.status()).toBe(302);
    };
    await create('/events', { name, date: '2027-01-15', status: 'ongoing', scoring_method: 'points' });
    await page.goto('/events');
    const url = await page.locator('tr').filter({ hasText: name }).getByTitle('View Event Details').getAttribute('href');
    const event_id = url.split('/').pop();
    for (const [i, person] of ['Ana Rivera', 'Lena Santos'].entries()) {
        await create('/contestants', { event_id, name: person, number: i + 1 });
        await create('/judges', { event_id, name: 'Judge ' + (i + 1), judge_number: i + 1 });
    }
    await create('/criteria', { event_id, name: 'Talent', max_points: 10, weight: 100 });
    await page.goto(url);
    await expect(page.getByText('Print all score sheets')).toBeVisible();
    await page.locator('.event-progress').getByText('Import scores').first().click();
    await expect(page.locator('#score-import')).toBeVisible();
}

test('superadmin downloads a template, reviews, corrects, then saves drafts for one judge', async ({ page }) => {
    await openImport(page, 'Spreadsheet check');
    await page.screenshot({ path: 'test-results/import.png' });
    const download = page.waitForEvent('download');
    await page.getByText('CSV template').click();
    const template = readFileSync(await (await download).path(), 'utf8');
    const csv = template.replace('Ana Rivera,', 'Ana Rivera,11').replace('Lena Santos,', 'Lena Santos,0');
    await page.locator('#sheet-files').setInputFiles({ name: 'scores.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
    await expect(page.locator('#review-count')).toContainText('1 invalid');
    await expect(page.locator('#save-import')).toBeDisabled();
    await page.getByLabel('Score for #1 Talent').fill('9.25');
    await expect(page.locator('#review-count')).toContainText('2 to save');
    await page.locator('#verify-import').check();
    await page.locator('#save-import').click();
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('.alert-success')).toContainText('2 scores imported');
    await expect(page.locator('[data-progress-saved]').first()).toHaveText('2 / 2');
    await expect(page.locator('[data-progress-saved]').nth(1)).toHaveText('0 / 2');
});

test('read a rotated photo of the printed PDF and reject it for another judge', async ({ page }) => {
    test.skip(!!spawnSync('pdftoppm', ['-v']).error, 'The PDF round-trip test needs Poppler.');
    await openImport(page, 'Paper sheet check');
    const pdf = await page.request.get(await page.getByText('Print score sheet', { exact: true }).getAttribute('href'));
    expect(pdf.status()).toBe(200);
    writeFileSync('test-results/score-sheet.pdf', await pdf.body());
    execFileSync('pdftoppm', ['-r', '144', '-singlefile', '-png', 'test-results/score-sheet.pdf', 'test-results/printed']);
    const photo = await page.evaluate(async ({ png, samples }) => {
        const img = new Image();
        img.src = 'data:image/png;base64,' + png;
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = img.height;
        canvas.height = img.width;
        const ctx = canvas.getContext('2d');
        ctx.translate(img.height, 0);
        ctx.rotate(Math.PI / 2);
        ctx.drawImage(img, 0, 0);
        // Mark the ones, tenths and hundredths boxes with held-out digit samples.
        const ink = document.createElement('canvas');
        ink.width = ink.height = 28;
        const pen = ink.getContext('2d');
        samples.forEach((sample, i) => {
            const pixels = pen.createImageData(28, 28);
            sample.forEach((v, j) => pixels.data[4*j+3] = Math.round(v * 255));
            pen.putImageData(pixels, 0, 0);
            ctx.drawImage(ink, [504, 532, 554][i]*2-18, 162*2-18, 36, 36);
        });
        return canvas.toDataURL('image/jpeg', .94).split(',')[1];
    }, {
        png: readFileSync('test-results/printed.png').toString('base64'),
        samples: [8, 5, 0].map(d => mnist[d].get(mnist[d].length - 1)),
    });
    const file = { name: 'photo.jpg', mimeType: 'image/jpeg', buffer: Buffer.from(photo, 'base64') };
    await page.locator('#sheet-photos').setInputFiles(file);
    await expect(page.locator('#sheet-review')).toBeVisible();
    await expect(page.getByLabel('Score for #1 Talent')).toHaveValue('8.50');
    await expect(page.getByLabel('Score for #2 Talent')).toHaveValue('');
    await page.screenshot({ path: 'test-results/import-review.png', fullPage: true });
    await page.locator('#verify-import').check();
    await expect(page.locator('#review-complete')).toBeDisabled();
    await page.locator('#clear-import').click();
    await page.locator('#sheet-judge').selectOption({ index: 1 });
    await page.waitForURL('**/score-import/*');
    await expect(page.locator('#sheet-judge option:checked')).toHaveText('Judge 2');
    await page.locator('#sheet-photos').setInputFiles(file);
    await expect(page.locator('#import-message')).toContainText('does not match');
    await expect(page.locator('#sheet-review')).toBeHidden();
    await page.locator('#sheet-judge').selectOption({ index: 0 });
    await expect(page.locator('#sheet-judge option:checked')).toHaveText('Judge 1');
    await page.locator('#sheet-photos').setInputFiles(file);
    await page.getByLabel('Score for #2 Talent').fill('9');
    await page.locator('#verify-import').check();
    await page.locator('#review-complete').click();
    await expect(page.locator('#complete-scores')).toContainText('8.50');
    await expect(page.locator('#complete-scores')).toContainText('9.00');
    await expect(page.locator('#finalize-import')).toBeDisabled();
    await page.locator('#confirm-complete').check();
    await page.locator('#finalize-import').click();
    await page.locator('#confirmOkBtn').click();
    await page.locator('#confirmCancelBtn').click();
    await expect(page.locator('#complete-review')).toBeVisible();
    await page.locator('#finalize-import').click();
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('.alert-success')).toContainText('All scores finalized for Judge 1', { timeout: 15000 });
    await expect(page.locator('.event-progress tbody tr').first()).toContainText('Finalized');
    await expect(page.locator('[data-progress-saved]').nth(1)).toHaveText('0 / 2');
});
