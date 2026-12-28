import { test, expect } from '@playwright/test';

async function loginJudge(page, code = 'E2E001') {
    await page.goto('/');
    for (let i = 0; i < code.length; i++) await page.locator(`#otp_${i}`).fill(code[i]);
    await page.locator('#btnLogin').click();
    await page.waitForURL('**/judge/dashboard');
    await page.goto('/scores');
    await expect(page.locator('#judge-scoring')).toBeVisible();
}

const pending = page => page.evaluate(() => Object.keys(localStorage).filter(key => key.startsWith('tabulation:')).flatMap(key => JSON.parse(localStorage.getItem(key))));

test('tablet scoring saves automatically and survives reload without script errors', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setViewportSize({ width: 820, height: 1180 });
    await loginJudge(page);
    const form = page.locator('.score-cell').first();
    await form.locator('input').fill('37.5');
    await expect(form).toHaveAttribute('data-saved', '37.50');
    await expect(form.locator('.cell-status')).toHaveText('Saved \u00b7 can be updated');
    await page.reload();
    await expect(page.locator('.score-cell').first().locator('input')).toHaveValue('37.50');
    await page.screenshot({ path: 'test-results/tablet-scoring.png', fullPage: true });
    expect(errors).toEqual([]);
});

test('rejected scores remain on the device across reload and sync after retry', async ({ page }) => {
    await loginJudge(page);
    await page.route('**/scores', route => route.request().method() === 'POST'
        ? route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ message: 'Test rejection: retry needed' }) })
        : route.continue());
    let form = page.locator('.score-cell').first();
    await form.locator('input').fill('41');
    await expect(form.locator('.cell-status')).toContainText('Needs attention');
    expect((await pending(page))[0].data.score).toBe('41');
    await page.reload();
    form = page.locator('.score-cell').first();
    await expect(form.locator('input')).toHaveValue('41');
    await expect(form.locator('.cell-status')).toContainText('Needs attention');
    await page.unroute('**/scores');
    await page.locator('#retry-scores').click();
    await expect(form).toHaveAttribute('data-saved', '41.00');
    expect(await pending(page)).toEqual([]);
});

test('offline edits are queued and acknowledged when the connection returns', async ({ page, context }) => {
    await loginJudge(page);
    const form = page.locator('.score-cell').first();
    await context.setOffline(true);
    await form.locator('input').fill('42');
    await expect(form.locator('.cell-status')).toContainText('Pending');
    expect((await pending(page))[0].data.score).toBe('42');
    await expect(page.locator('#finalize-scores')).toBeDisabled();
    await context.setOffline(false);
    await expect(form).toHaveAttribute('data-saved', '42.00');
    expect(await pending(page)).toEqual([]);
});

test('phone controls remain usable without horizontal page overflow', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await loginJudge(page, 'E2E002');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth);
    expect(overflow).toBe(false);
    const input = await page.locator('.score-cell input').first().boundingBox();
    const button = await page.locator('.score-cell button').first().boundingBox();
    expect(input.height).toBeGreaterThanOrEqual(44);
    expect(button.height).toBeGreaterThanOrEqual(44);
    await page.screenshot({ path: 'test-results/phone-scoring.png', fullPage: true });
});

test('admin progress updates when a judge saves, without reloading the page', async ({ page, browser }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/admin');
    await page.locator('#admin_email').fill('admin@example.test');
    await page.locator('#btnStep1').click();
    await page.locator('#admin_password').fill('browser-test-only');
    await page.locator('#btnStep2').click();
    await page.waitForURL('**/admin/dashboard');
    await page.goto('/events/1');
    await expect(page.locator('.event-progress')).toBeVisible();
    const before = Number((await page.locator('[data-judge-id="2"] [data-progress-saved]').textContent()).split('/')[0]);
    await page.evaluate(() => { window.e2eMarker = 'alive'; });
    const judgeContext = await browser.newContext();
    try {
        const judgePage = await judgeContext.newPage();
        await loginJudge(judgePage, 'E2E002');
        await judgePage.locator('details').evaluateAll(cards => cards.forEach(card => { card.open = true; }));
        const empty = judgePage.locator('.score-cell[data-saved=""]').first();
        const contestantId = await empty.getAttribute('data-contestant');
        const criteriaId = await empty.getAttribute('data-criteria');
        const form = judgePage.locator(`.score-cell[data-contestant="${contestantId}"][data-criteria="${criteriaId}"]`);
        await form.locator('input').fill('45');
        await expect(form).toHaveAttribute('data-saved', '45.00');
        await page.bringToFront();
        await expect(page.locator('[data-judge-id="2"] [data-progress-saved]')).toHaveText(`${before + 1} / 4`, { timeout: 15000 });
        expect(await page.evaluate(() => window.e2eMarker)).toBe('alive');
        expect(errors).toEqual([]);
        await page.screenshot({ path: 'test-results/admin-progress.png', fullPage: true });
    } finally { await judgeContext.close(); }
});

test('judges finalize complete sheets and the administrator finalizes the event', async ({ page }) => {
    for (const [code, value] of [['E2E001', '35'], ['E2E002', '40']]) {
        await loginJudge(page, code);
        await page.locator('details').evaluateAll(cards => cards.forEach(card => { card.open = true; }));
        for (const form of await page.locator('.score-cell').all()) {
            await form.locator('input').fill(value);
            await expect(form).toHaveAttribute('data-saved', `${value}.00`);
        }
        page.once('dialog', dialog => dialog.accept());
        await page.locator('#finalize-scores').click();
        await expect(page.locator('.score-cell input:disabled')).toHaveCount(4);
    }
    await page.goto('/admin');
    await page.locator('#admin_email').fill('admin@example.test');
    await page.locator('#btnStep1').click();
    await page.locator('#admin_password').fill('browser-test-only');
    await page.locator('#btnStep2').click();
    await page.waitForURL('**/admin/dashboard');
    await page.goto('/events/1');
    await expect(page.getByRole('button', { name: 'Finalize event results' })).toBeEnabled();
    await page.getByRole('button', { name: 'Finalize event results' }).click();
    await expect(page.locator('.event-progress')).toContainText('Results finalized');
    for (const path of ['/tabulation/print?event_id=1&admin_name=Test%20Admin', '/tabulation/print-category/1', '/tabulation/print-judge/1/1']) {
        const pdf = await page.request.get(path);
        expect(pdf.status()).toBe(200);
        expect(pdf.headers()['content-type']).toContain('application/pdf');
        expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
    }
    await page.goto('/results/1');
    await expect(page.locator('body')).toContainText('75.00%');
    await loginJudge(page);
    await expect(page.locator('.score-cell input:disabled')).toHaveCount(4);
    await expect(page.locator('#judge-scoring')).toContainText('This event is closed for scoring');
});
