import { test, expect } from '@playwright/test';

async function checkIcons(page) {
    const icons = page.locator('i.fas');
    await expect(icons.first()).toBeAttached();
    const missing = await icons.evaluateAll(async nodes => {
        const faces = await document.fonts.load('900 16px "Font Awesome 6 Free"');
        if (!faces.length) return ['Local solid font'];
        return nodes.filter(node => {
            const style = getComputedStyle(node, '::before');
            return !style.fontFamily.includes('Font Awesome 6 Free') || ['none', 'normal', '""'].includes(style.content);
        }).map(node => node.className);
    });
    expect(missing).toEqual([]);
}

test('Font Awesome renders locally across login, navigation, actions and dialogs', async ({ page }) => {
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('/');
    await checkIcons(page);
    await page.goto('/superadmin');
    const eye = page.locator('#saPwdToggle');
    await eye.click();
    await expect(page.locator('#saPwdToggle.fa-eye-slash')).toBeVisible();
    await eye.click();
    await expect(page.locator('#saPwdToggle.fa-eye')).toBeVisible();
    await checkIcons(page);

    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    await page.locator('#admin-welcome-overlay button').click();
    await checkIcons(page);
    await page.locator('#sidebarToggleBtn').click();
    await expect(page.locator('#toggle-icon.fa-chevron-right')).toBeVisible();
    await page.locator('#sidebarToggleBtn').click();
    await expect(page.locator('#toggle-icon.fa-chevron-left')).toBeVisible();

    await page.goto('/events');
    await checkIcons(page);
    await page.screenshot({ path: 'test-results/fontawesome-events.png' });
    await page.getByTitle('Delete Event', { exact: true }).first().click();
    await expect(page.locator('#confirmIcon .fa-exclamation-triangle')).toBeVisible();
    await checkIcons(page);
    await page.locator('#confirmCancelBtn').click();

    await page.goto('/events/1');
    await expect(page.locator('.event-progress .fa-award')).toBeVisible();
    await checkIcons(page);
    await page.goto('/results/1');
    await expect(page.locator('#autoRefreshTimer .fa-sync-alt')).toBeVisible();
    await checkIcons(page);
    expect(errors).toEqual([]);
});
