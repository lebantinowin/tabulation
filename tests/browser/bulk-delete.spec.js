import { test, expect } from '@playwright/test';

test('superadmin can cancel, delete, restore and permanently delete selections on the correct tab', async ({ page }) => {
    await page.goto('/superadmin');
    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    await page.goto('/events/1');
    await page.locator('#bulk-criteria [data-select-all]').check();
    await expect(page.locator('#bulk-criteria [data-selected-count]')).toHaveText('2 selected');
    await page.locator('.event-tabs').getByText('Judges').click();
    await expect(page.locator('#bulk-judges button')).toBeDisabled();
    await expect(page.locator('[form="bulk-judges"]:checked')).toHaveCount(0);

    await page.goto('/judges');
    const toolbar = page.locator('#bulk-judges');
    const master = toolbar.getByRole('checkbox');
    const remove = toolbar.getByRole('button', { name: /delete selected/i });
    await expect(remove).toBeDisabled();
    await master.check();
    await expect(toolbar.getByRole('status')).toHaveText('4 selected');
    await master.uncheck();
    await page.getByLabel('Select Unassigned Judge 1').check();
    await page.getByLabel('Select Unassigned Judge 2').check();
    await expect(master).toHaveJSProperty('indeterminate', true);
    await page.screenshot({ path: 'test-results/bulk-judges.png', fullPage: true });
    await remove.click();
    await expect(page.locator('#confirmTitle')).toHaveText('Delete 2 judges?');
    await page.locator('#confirmCancelBtn').click();
    await expect(toolbar.getByRole('status')).toHaveText('2 selected');
    await remove.click();
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('.alert-success')).toContainText('2 judges deleted successfully.');
    await expect(page.getByLabel('Select Test Judge 1')).toBeVisible();
    await expect(page.getByLabel('Select Unassigned Judge 1')).toHaveCount(0);

    await page.goto('/trash');
    await page.locator('[data-tab="judges"]').click();
    const restore = toolbar.getByRole('button', { name: 'Restore selected' });
    await expect(restore).toBeDisabled();
    await master.check();
    await page.screenshot({ path: 'test-results/trash-restore.png', fullPage: true });
    await restore.click();
    await expect(page.locator('#confirmTitle')).toHaveText('Restore 2 judges?');
    await page.locator('#confirmCancelBtn').click();
    await expect(toolbar.getByRole('status')).toHaveText('2 selected');
    await restore.click();
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('#judges')).toBeVisible();
    await expect(page.locator('#judges')).toContainText('No deleted judges');
    await expect(page.locator('.alert-success')).toContainText('2 judges restored successfully.');

    await page.goto('/judges');
    await page.getByLabel('Select Unassigned Judge 1').check();
    await page.getByLabel('Select Unassigned Judge 2').check();
    await remove.click();
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('.alert-success')).toContainText('2 judges deleted successfully.');
    await page.goto('/trash?tab=judges');
    await master.check();
    await remove.click();
    await expect(page.locator('#confirmTitle')).toHaveText('Permanently delete 2 judges?');
    await expect(page.locator('#confirmMessage')).toContainText('cannot be undone');
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('#judges')).toBeVisible();
    await expect(page.locator('#judges')).toContainText('No deleted judges');
    await expect(page.locator('.alert-success')).toContainText('2 judges permanently deleted successfully.');
});

test('score selection tracks saved scores and stays disabled while an edit is pending', async ({ page, context }) => {
    await page.goto('/');
    for (const [i, char] of [...'E2E001'].entries()) await page.locator('#otp_' + i).fill(char);
    await page.locator('#btnLogin').click();
    await page.waitForURL('**/judge/dashboard');
    await page.goto('/scores');
    const cells = page.locator('.score-cell');
    for (let i = 0; i < 2; i++) {
        await cells.nth(i).locator('input').fill('35');
        await expect(cells.nth(i)).toHaveAttribute('data-saved', '35.00');
    }
    await page.locator('#manage-scores summary').click();
    const master = page.locator('#bulk-scores [data-select-all]');
    await master.check();
    await expect(page.locator('#bulk-scores [data-selected-count]')).toHaveText('2 selected');
    await page.screenshot({ path: 'test-results/bulk-scores.png', fullPage: true });
    await context.setOffline(true);
    await cells.first().locator('input').fill('42');
    await expect(master).toBeDisabled();
    await expect(page.locator('#bulk-scores button')).toBeDisabled();
    await context.setOffline(false);
    await expect(cells.first()).toHaveAttribute('data-saved', '42.00');
    await master.check();
    await page.locator('#bulk-scores button').click();
    await page.locator('#confirmOkBtn').click();
    await expect(page.locator('.alert-success')).toContainText('2 scores deleted successfully.');
    await expect(cells.first().locator('input')).toHaveValue('');
    await expect(page.locator('#manage-scores')).toBeHidden();
});
