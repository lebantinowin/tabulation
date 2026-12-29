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

test.describe('contestant views', () => {
    test.use({ hasTouch: true });

    test('switch layouts, swipe and navigate without losing unsynced scores', async ({ page, context }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await loginJudge(page, 'E2E002');
        const list = page.getByRole('button', { name: 'List', exact: true });
        const card = page.getByRole('button', { name: 'Card', exact: true });
        const contestants = page.locator('.contestant-scorecard');
        const first = contestants.first();
        const second = contestants.nth(1);
        const cell = first.locator('.score-cell').first();
        const nav = page.getByRole('navigation', { name: 'Contestant navigation' });
        const prev = nav.getByRole('button', { name: 'Previous contestant' });
        const next = nav.getByRole('button', { name: 'Next contestant' });
        await expect(list).toHaveAttribute('aria-pressed', 'true');
        await expect(nav).toBeHidden();
        await expect(second).toBeVisible();
        await card.click();
        await expect(page.locator('.score-cell')).toHaveCount(4);
        await expect(second).toBeHidden();
        await expect(prev).toBeDisabled();
        await expect(nav.locator('output')).toHaveText('1 of 2');
        await expect(nav.locator('[aria-current=true]')).toHaveAttribute('data-index', '0');
        await first.locator('summary').click();
        await expect(cell).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await page.screenshot({ path: 'test-results/score-card-phone.png', fullPage: true });

        await context.setOffline(true);
        await cell.locator('input').fill('34.75');
        const touch = await context.newCDPSession(page);
        const swipe = async direction => {
            const box = await page.locator('.contestant-scorecard:visible summary').boundingBox();
            const y = box.y + box.height / 2;
            for (let i = 0; i <= 6; i++) {
                const x = box.x + box.width * (.5 + direction * (i - 3) / 10);
                await touch.send('Input.dispatchTouchEvent', { type: i ? 'touchMove' : 'touchStart', touchPoints: [{ x, y }] });
            }
            await touch.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
        };
        await swipe(-1);
        await expect(nav.locator('output')).toHaveText('2 of 2');
        await expect(second.locator('input').first()).toBeVisible();
        await expect(next).toBeDisabled();
        await swipe(1);
        await expect(cell.locator('input')).toHaveValue('34.75');
        await expect(first.locator('.contestant-progress')).toHaveText('Update pending');
        await next.click();
        await prev.click();
        await nav.locator('[data-index="1"]').click();
        await expect(second).toBeVisible();
        await list.click();
        await expect(first).toBeVisible();
        await expect(second.locator('input').first()).toBeVisible();
        await expect(cell.locator('input')).toHaveValue('34.75');
        await expect(page.locator('#finalize-scores')).toBeDisabled();
        expect(await pending(page)).toHaveLength(1);
        await context.setOffline(false);
        await expect(cell).toHaveAttribute('data-saved', '34.75');

        await page.setViewportSize({ width: 1280, height: 800 });
        await card.click();
        await expect(second).toBeVisible();
        await card.press('ArrowLeft');
        await expect(first).toBeVisible();
        await page.screenshot({ path: 'test-results/score-card-desktop.png', fullPage: true, animations: 'disabled' });
        await page.reload();
        await expect(list).toHaveAttribute('aria-pressed', 'true');
        await expect(cell.locator('input')).toHaveValue('34.75');
    });
});

test('tablet scoring saves automatically and survives reload without script errors', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setViewportSize({ width: 820, height: 1180 });
    await loginJudge(page);
    const form = page.locator('.score-cell').first();
    await form.locator('input').fill('37.5');
    await expect(form).toHaveAttribute('data-saved', '37.50');
    await expect(page.locator('#manage-scores, #bulk-scores')).toHaveCount(0);
    await expect(page.locator('.contestant-progress').first()).toHaveText('1 of 2 scored');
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
    await expect(page.locator('.contestant-progress').first()).toHaveText('Update pending');
    expect((await pending(page))[0].data.score).toBe('42');
    await expect(page.locator('#finalize-scores')).toBeDisabled();
    await context.setOffline(false);
    await expect(form).toHaveAttribute('data-saved', '42.00');
    expect(await pending(page)).toEqual([]);
});

test('phone controls remain usable without horizontal page overflow', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await loginJudge(page, 'E2E002');
    const summary = page.locator('.page-header .scoring-summary');
    await expect(summary).toContainText('Percentage-Based');
    await expect(summary).toContainText('100% maximum');
    await expect(summary).toBeInViewport({ ratio: 1 });
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth);
    expect(overflow).toBe(false);
    const input = await page.locator('.score-cell input').first().boundingBox();
    await expect(page.locator('.score-cell button')).toHaveCount(0);
    expect(input.height).toBeGreaterThanOrEqual(44);
    await page.screenshot({ path: 'test-results/phone-scoring.png', fullPage: true });
});

test('criterion limits clamp immediately on the autosave, create and edit forms', async ({ page }) => {
    await loginJudge(page);
    const cell = page.locator('.score-cell').first();
    await cell.locator('input').fill('55');
    await expect(cell.locator('input')).toHaveValue('50');
    await expect(cell).toHaveAttribute('data-saved', '50.00');
    const id = await cell.getAttribute('data-score-id');
    await page.goto('/scores/create');
    await page.locator('#criteria_id').selectOption({ index: 1 });
    await page.locator('#score').fill('51');
    await expect(page.locator('#score')).toHaveValue('50');
    await page.goto('/scores/' + id + '/edit');
    await page.locator('#score').fill('50.01');
    await expect(page.locator('#score')).toHaveValue('50');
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
    test.setTimeout(125000);
    for (const [code, value] of [['E2E001', '35'], ['E2E002', '40']]) {
        await loginJudge(page, code);
        await page.locator('details').evaluateAll(cards => cards.forEach(card => { card.open = true; }));
        for (const form of await page.locator('.score-cell').all()) {
            await form.locator('input').fill(value);
            await expect(form).toHaveAttribute('data-saved', `${value}.00`);
        }
        if (code === 'E2E002') {
            await page.locator('[data-score-view="card"]').click();
            await expect(page.locator('.contestant-scorecard:visible')).toHaveCount(1);
        }
        await page.locator('#finalize-scores').click();
        await expect(page.locator('#confirmTitle')).toHaveText('Finalize all scores?');
        await page.locator('#confirmOkBtn').click();
        await expect(page.locator('#confirmMessage strong')).toHaveText('5');
        if (code === 'E2E001') {
            await page.locator('#confirmCancelBtn').click();
            await expect(page.locator('#confirmModal')).toBeHidden();
            await expect(page.locator('.score-cell input:enabled')).toHaveCount(4);
            await page.locator('#finalize-scores').click();
            await page.locator('#confirmOkBtn').click();
        }
        const start = Date.now();
        await expect(page.locator('.score-cell input:disabled')).toHaveCount(4, { timeout: 15000 });
        expect(Date.now() - start).toBeGreaterThanOrEqual(4500);
        await expect(page.locator('.contestant-scorecard[open]')).toHaveCount(0);
        await expect(page.locator('#finalize-scores')).toHaveCount(0);
        await expect(page.locator('#feedbackModal')).toBeVisible();
        await page.locator('#feedbackModal .feedback-star').nth(3).click();
        await page.locator('#feedback-suggestion').fill('Review test');
        await page.getByRole('button', { name: 'Submit feedback' }).click();
        await page.getByRole('button', { name: 'Update feedback' }).click();
        await expect(page.locator('#feedback-suggestion')).toHaveValue('Review test');
        await page.locator('#feedbackModal .feedback-star').last().click();
        await page.getByRole('button', { name: 'Save feedback' }).click();
        await expect(page.locator('.alert-success')).toContainText('Feedback updated');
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
    await page.goto('/superadmin');
    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    await page.goto('/results/1');
    await page.getByRole('button', { name: 'Reopen results' }).click();
    await page.getByRole('button', { name: 'Reset Scores' }).click();
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('#confirmTitle')).toHaveText('Resetting Scores');
    await expect(page.locator('.event-progress')).toContainText('0 of 8 scores saved', { timeout: 15000 });
    await loginJudge(page);
    await expect(page.locator('.score-cell input:enabled')).toHaveCount(4);
    await page.locator('.score-cell input').first().fill('21');
    await expect(page.locator('.score-cell').first()).toHaveAttribute('data-saved', '21.00');
});
