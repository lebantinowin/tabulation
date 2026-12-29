import { test, expect } from '@playwright/test';
import { randomBytes } from 'node:crypto';

test('the plain Superadmin label opens the password form on desktop and mobile', async ({ page }) => {
    await page.goto('/superadmin');
    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    await page.locator('#admin-welcome-overlay button').click();

    const entry = page.getByRole('button', { name: 'Superadmin, open Site Admin' });
    const appearance = () => entry.evaluate(node => {
        const style = getComputedStyle(node);
        return [style.color, style.backgroundColor, style.font, style.textDecorationLine, style.cursor];
    });
    const normal = await appearance();
    await entry.hover();
    expect(await appearance()).toEqual(normal);
    await expect(entry).toHaveCSS('cursor', 'default');
    await expect(entry).toHaveCSS('text-decoration-line', 'none');
    await expect(entry).not.toHaveAttribute('title');
    await entry.click();
    await expect(page.getByRole('heading', { name: 'Site Admin' })).toBeVisible();
    const username = page.locator('form:has(#current_password) input[autocomplete="username"]');
    await expect(username).toHaveCount(1);
    await expect(username).toBeVisible();
    await expect(username).toHaveValue('superadmin@example.test');
    await expect(username).toHaveAttribute('readonly', '');
    await page.screenshot({ path: 'test-results/site-admin.png' });
    await page.getByRole('link', { name: 'Cancel' }).click();

    await page.setViewportSize({ width: 375, height: 812 });
    await expect(entry).toBeVisible();
    expect(await entry.evaluate(node => node.getBoundingClientRect().right <= node.closest('nav').getBoundingClientRect().right)).toBe(true);
    await entry.click();
    await expect(page.getByRole('heading', { name: 'Change Password' })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
    await page.screenshot({ path: 'test-results/site-admin-mobile.png' });
    const reveal = page.getByRole('button', { name: 'Show current password' });
    await reveal.click();
    await expect(page.locator('#current_password')).toHaveAttribute('type', 'text');
    await reveal.click();
    await expect(page.locator('#current_password')).toHaveAttribute('type', 'password');

    const change = async (oldPassword, newPassword) => {
        await page.locator('#current_password').fill(oldPassword);
        await page.locator('#password').fill(newPassword);
        await page.locator('#password_confirmation').fill(newPassword);
        await page.getByRole('button', { name: 'Change Password' }).click();
    };
    const next = randomBytes(18).toString('hex');
    await change('incorrect', next);
    await expect(page.getByText('The current password is incorrect.')).toBeVisible();
    await expect(page.locator('#password')).toHaveValue('');
    await change('browser-test-only', next);
    await expect(page.getByRole('status')).toHaveText('Password changed successfully.');
    // Restore the shared test fixture for subsequent browser tests.
    await change(next, 'browser-test-only');
    await expect(page.locator('#current_password')).toHaveValue('');
    await expect(page.getByRole('status')).toHaveText('Password changed successfully.');
});
