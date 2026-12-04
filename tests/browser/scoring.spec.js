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
    await expect(form.locator('.cell-status')).toHaveText('Saved');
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
