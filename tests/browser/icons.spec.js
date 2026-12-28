import { test, expect } from '@playwright/test';

async function checkIcons(page) {
    const icons = page.locator('lucide-icon');
    await expect(icons.first().locator('svg.lucide')).toHaveCount(1);
    const invalid = await icons.evaluateAll(nodes => nodes.filter(node => {
        const svg = node.querySelector('svg.lucide');
        return !svg || !svg.childElementCount || getComputedStyle(svg).strokeWidth !== '3px';
    }).map(node => node.getAttribute('name')));
    expect(invalid).toEqual([]);
}

test('Lucide icons keep a 3px stroke across login, navigation, actions and dialogs', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/');
    await checkIcons(page);
    await page.goto('/superadmin');
    const eye = page.locator('#saPwdToggle');
    await eye.click();
    await expect(eye.locator('.lucide-eye-off')).toBeVisible();
    await eye.click();
    await expect(eye.locator('.lucide-eye')).toBeVisible();
    await checkIcons(page);

    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    await page.locator('#admin-welcome-overlay button').click();
    await checkIcons(page);
    await page.locator('#sidebarToggleBtn').click();
    await expect(page.locator('#toggle-icon .lucide-chevron-right')).toBeVisible();
    await page.locator('#sidebarToggleBtn').click();
    await expect(page.locator('#toggle-icon .lucide-chevron-left')).toBeVisible();

    await page.goto('/events');
    await checkIcons(page);
    await page.screenshot({ path: 'test-results/lucide-events.png' });
    await page.getByTitle('Delete Event', { exact: true }).first().click();
    await expect(page.locator('#confirmIcon .lucide-triangle-alert')).toBeVisible();
    await checkIcons(page);
    await page.locator('#confirmCancelBtn').click();

    await page.goto('/events/1');
    await expect(page.locator('.event-progress .lucide-award')).toBeVisible();
    await checkIcons(page);
    await page.goto('/results/1');
    await expect(page.locator('#autoRefreshTimer .lucide-refresh-cw')).toBeVisible();
    await checkIcons(page);
    expect(errors).toEqual([]);
});
