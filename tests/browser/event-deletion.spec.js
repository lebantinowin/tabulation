import { expect, test } from '@playwright/test';

test('deleting and restoring a finalized event preserves its scores without reopening results', async ({ page, browser }) => {
    test.setTimeout(90000);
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
    const name = 'Event deletion check';
    await create('/events', { name, date: '2026-12-28', status: 'ongoing', scoring_method: 'points' });
    await page.goto('/events');
    const url = await page.locator('tr').filter({ hasText: name }).getByTitle('View Event Details').getAttribute('href');
    const event_id = url.split('/').pop();
    await create('/contestants', { event_id, name: 'Contestant', number: 1 });
    await create('/criteria', { event_id, name: 'Talent', max_points: 10, weight: 100 });
    await create('/judges', { event_id, name: 'Panelist', judge_number: 1 });
    await page.goto(url);
    await page.goto(await page.getByTitle('View Judge Details').getAttribute('href'));
    const code = (await page.locator('#loginCode').innerText()).trim();
    const judge = await browser.newPage();
    try {
        await judge.goto('/');
        for (const [i, digit] of [...code].entries()) await judge.locator('#otp_' + i).fill(digit);
        await judge.locator('#btnLogin').click();
        await judge.waitForURL('**/judge/dashboard');
        await judge.goto('/scores');
        await judge.locator('.score-cell input').fill('9');
        await judge.locator('#finalize-scores').click();
        await judge.locator('#confirmOkBtn').click();
        await expect(judge.locator('.score-cell input')).toBeDisabled({ timeout: 15000 });
    } finally {
        await judge.close();
    }

    await create('/tabulation/lock', { event_id });
    await page.goto('/events');
    const row = page.locator('tr').filter({ hasText: name });
    await expect(row.getByTitle('Delete Event', { exact: true })).toBeVisible();
    await expect(row.locator('.bulk-check')).toBeEnabled();
    await row.getByTitle('View Event Details').click();
    await expect(page.locator('.event-progress')).toContainText('Results finalized');
    await expect(page.getByRole('button', { name: 'Reopen results' })).toBeVisible();
    await page.getByTitle('Delete Event', { exact: true }).click();
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('.alert-success')).toContainText('Event deleted successfully.');
    await expect(row).toHaveCount(0);

    for (const list of ['/contestants', '/judges']) {
        await page.goto(list);
        await expect(page.locator('tr').filter({ hasText: name }).locator('.bulk-check')).toBeDisabled();
    }
    await page.goto('/trash?tab=events');
    const trashed = page.locator('#events tr').filter({ hasText: name });
    await expect(trashed.locator('.bulk-check')).toBeEnabled();
    await trashed.getByTitle('Restore Event', { exact: true }).click();
    await expect(trashed).toHaveCount(0);
    await page.goto(url);
    await expect(page.locator('.event-progress')).toContainText('Results finalized');
    await page.goto('/results/' + event_id);
    await expect(page.locator('#resultsTableBody')).toContainText('9.00 / 10');
});
