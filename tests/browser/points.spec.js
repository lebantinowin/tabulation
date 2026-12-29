import { test, expect } from '@playwright/test';

async function expectPointsBadge(summary, maximum) {
    await expect(summary.locator('.fa-award')).toBeVisible();
    await expect(summary.locator('span')).toHaveText('POINTS-BASED');
    await expect(summary.locator('strong')).toHaveText(maximum + ' points possible');
}

test('admins can select a points template and weight fields follow the selected event', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/superadmin');
    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    await page.goto('/events/create');
    await expect(page.locator('#scoring_method')).toHaveValue('percentage');
    await expect(page.locator('#scoring_preset')).toBeHidden();
    await page.locator('#name').fill('Points Browser Test');
    await page.locator('#date').fill('2026-12-10');
    await page.locator('#scoring_method').selectOption('points');
    await page.locator('#scoring_preset').selectOption('santiago_prelims');
    await expect(page.locator('#preset-description')).toContainText('50 points');
    await page.getByRole('button', { name: 'Create Event' }).click();
    await page.locator('tr').filter({ hasText: 'Points Browser Test' }).getByTitle('View Event Details').click();
    await expect(page.locator('#tab-criteria tbody tr')).toHaveCount(5);
    const summary = page.locator('.progress-heading .scoring-summary');
    await expectPointsBadge(summary, 50);
    await expect(page.locator('#tab-criteria .criteria-total')).toHaveText('50 points total');
    await page.locator('.event-progress .progress-heading').screenshot({ path: 'test-results/points-progress.png' });
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(summary).toBeInViewport({ ratio: 1 });
    await page.setViewportSize({ width: 1280, height: 720 });
    await page.locator('#tab-criteria').getByTitle('Edit', { exact: true }).first().click();
    await expect(page.locator('#max_points')).toHaveValue('10');
    await expect(page.locator('#weight')).toBeDisabled();
    await expect(page.locator('#weight')).toBeHidden();
    await expect(page.locator('#point-total')).toContainText('50 points');
    await page.locator('#event_id').selectOption('1');
    await expect(page.locator('#weight')).toBeVisible();
    await expect(page.locator('#weight')).toBeEnabled();
    await page.goto('/criteria/create?event_id=1');
    await expect(page.locator('#weight')).toBeVisible();
    await expect(page.locator('#weight-remaining')).toContainText('0.00% available');
    expect(errors).toEqual([]);
});

test('a judge can score both Santiago rounds and an admin resolves both ties without editing scores', async ({ page, browser }) => {
    test.setTimeout(135000);
    page.setDefaultTimeout(15000);
    await page.goto('/superadmin');
    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    const _token = await page.locator('input[name="_token"]').first().inputValue();
    const create = async (path, data) => {
        const response = await page.request.post(path, { form: { _token, ...data }, maxRedirects: 0 });
        expect(response.status()).toBe(302);
    };
    await create('/events', { name: 'Round Trip', date: '2026-12-11', status: 'ongoing',
        scoring_method: 'points', scoring_preset: 'santiago_prelims' });
    await page.goto('/events');
    const url = await page.locator('tr').filter({ hasText: 'Round Trip' }).getByTitle('View Event Details').getAttribute('href');
    const event_id = url.split('/').pop();
    const longName = 'MARIA ISABELLA CATHERINE DE LOS SANTOS';
    for (let number = 1; number <= 6; number++) {
        const name = number === 1 ? longName : number === 3 ? 'ALEXANDRA' + 'VILLANUEVA'.repeat(3) : 'Candidate ' + number;
        await create('/contestants', { event_id, name, number });
    }
    await create('/judges', { event_id, name: 'Panelist', judge_number: 1 });
    expect((await page.goto(url)).status()).toBe(200);
    const judgeUrl = await page.getByTitle('View Judge Details').getAttribute('href');
    await page.goto(judgeUrl);
    const code = (await page.locator('#loginCode').innerText()).trim();
    const judge = await browser.newPage();
    try {
        await judge.goto('/');
        for (const [i, digit] of [...code].entries()) await judge.locator('#otp_' + i).fill(digit);
        await judge.locator('#btnLogin').click();
        await judge.waitForURL('**/judge/dashboard');
        await expectPointsBadge(judge.locator('.judge-event-heading .scoring-summary'), 50);
        await judge.locator('.wp-btn').click();
        await judge.locator('#agreement-overlay input[type=checkbox]').check();
        await judge.getByRole('button', { name: 'Accept Agreement' }).click();
        await expect(judge.locator('#agreement-overlay')).toHaveCount(0);
        await judge.locator('.judge-event-banner').screenshot({ path: 'test-results/points-banner.png' });
        await judge.setViewportSize({ width: 390, height: 844 });
        await judge.locator('.judge-event-banner').screenshot({ path: 'test-results/points-banner-phone.png', animations: 'disabled' });
        await expect(judge.locator('.judge-event-heading .scoring-summary')).toBeInViewport({ ratio: 1 });
        const scoreRound = async (points, expected) => {
            await judge.goto('/scores');
            const grid = judge.locator('#judge-scoring');
            const summary = grid.locator('.page-header .scoring-summary');
            await expectPointsBadge(summary, expected === 30 ? 50 : 20);
            await expect(summary).toBeInViewport({ ratio: 1 });
            const token = await grid.getAttribute('data-csrf');
            const cells = await grid.locator('.score-cell').evaluateAll(forms => forms.map(form => ({
                contestant_id: form.dataset.contestant, criteria_id: form.dataset.criteria,
                number: Number(form.closest('details').dataset.number),
            })));
            expect(cells).toHaveLength(expected);
            for (const { contestant_id, criteria_id, number } of cells.slice(1)) {
                const response = await judge.request.post('/scores', { headers: { Accept: 'application/json' },
                    form: { _token: token, contestant_id, criteria_id, score: points[number - 1] } });
                expect(response.status()).toBe(200);
            }
            await judge.reload();
            await grid.locator('.score-cell input').first().fill(String(points[0]));
            const card = grid.locator('.contestant-scorecard').first();
            const progress = card.locator('.contestant-progress');
            const total = card.locator('.saved-points');
            await expect(progress).toHaveText('Complete');
            await expect(total).toBeVisible();
            await expect(total).toHaveText(expected === 30 ? '45.00 / 50' : '18.50 / 20');
            await expect(grid.locator('#manage-scores, #bulk-scores')).toHaveCount(0);
            const label = await progress.boundingBox();
            expect((await total.boundingBox()).y).toBeGreaterThanOrEqual(label.y + label.height);
            await card.locator('summary').screenshot({ path: expected === 30 ? 'test-results/completed-phone.png' : 'test-results/completed-desktop.png' });
            if (expected === 30) {
                await judge.context().setOffline(true);
                await card.locator('input').first().fill('8');
                await expect(progress).toHaveText('Update pending');
                await expect(total).toBeHidden();
                await card.locator('input').first().fill(String(points[0]));
                await judge.context().setOffline(false);
                await expect(total).toBeVisible();
                await expect(total).toHaveText('45.00 / 50');
            }
            await judge.locator('#finalize-scores').click();
            await judge.locator('#confirmOkBtn').click();
            await expect(judge.locator('#confirmTitle')).toHaveText('Finalizing Scores');
            await expect(grid.locator('.score-cell input:disabled')).toHaveCount(expected, { timeout: 15000 });
            await expect(grid.locator('.contestant-scorecard[open]')).toHaveCount(0);
            await expect(grid.locator('.unlock-score-form')).toHaveCount(0);
            await expect(progress).toHaveText('Finalized');
            await expect(total).toBeVisible();
        };

        await scoreRound([9, 10, 8, 7, 6, 6], 30);
        await page.goto(url);
        const finalize = page.getByRole('button', { name: 'Finalize event results' });
        await finalize.click();
        await expect(page.locator('.event-progress')).toContainText('Results finalized');
        await page.getByTitle('Create Part 2 or Advance Round').click();
        await expect(page.getByText(/Tie at the Top 5 cutoff/)).toBeVisible();
        await page.locator('label').filter({ hasText: 'Candidate 6' }).locator('input[type=checkbox]').check();
        await page.getByRole('button', { name: 'Confirm Top 5 and create final' }).click();
        await expectPointsBadge(page.locator('.event-progress .scoring-summary'), 20);
        await expect(page.locator('#tab-criteria .criteria-total')).toHaveText('20 points total');
        const finalId = page.url().split('/').pop();
        await judge.setViewportSize({ width: 1280, height: 720 });
        await scoreRound([9.25, 9.25, 9, 8, 0, 7], 10);
        await page.reload();
        const choices = page.locator('select[id^=placement-]');
        await expect(choices).toHaveCount(2);
        await choices.first().selectOption('2');
        await choices.last().selectOption('1');
        await finalize.click();
        await expect(page.locator('.event-progress')).toContainText('Results finalized');
        await page.goto('/results/' + finalId);
        await expect(page.locator('.scoring-summary')).toHaveCount(1);
        await expectPointsBadge(page.locator('.scoring-summary'), 20);
        const winner = page.locator('#resultsTableBody tr').first();
        await expect(winner).toContainText('Candidate 2');
        await expect(winner).toContainText('Miss Santiago 2026');
        await expect(winner).toContainText('18.50 / 20');
        const checkNames = async table => {
            const names = table.locator('td.sticky-col-left-2');
            await expect(names.filter({ hasText: longName })).toBeVisible();
            expect(await names.evaluateAll(cells => cells.every(cell => cell.scrollWidth <= cell.clientWidth + 1))).toBe(true);
        };
        await checkNames(page.locator('#overallTableWrapper'));
        await checkNames(page.locator('.tab-content.active .ranking-table'));
        await page.locator('#overallTableWrapper').screenshot({ path: 'test-results/long-names.png' });
        await page.goto('/tabulation/results?event_id=' + finalId);
        await checkNames(page.locator('#overallTableWrapper'));
        await judge.goto('/results/' + finalId);
        await expectPointsBadge(judge.locator('.scoring-summary'), 20);
        await expect(judge.locator('.scoring-heading')).toContainText('Results finalized');
        await judge.setViewportSize({ width: 390, height: 844 });
        const rankings = judge.locator('#overallTableWrapper');
        await expect(rankings.locator('td.sticky-col-left-2').first()).toHaveCSS('position', 'static');
        await checkNames(rankings);
        await rankings.screenshot({ path: 'test-results/long-names-phone.png', animations: 'disabled' });
        expect(await rankings.evaluate(wrapper => {
            const cell = wrapper.querySelector('td.sticky-col-left-2');
            return cell.getBoundingClientRect().right <= wrapper.getBoundingClientRect().right + 1;
        })).toBe(true);
    } finally {
        await judge.close();
    }
});
