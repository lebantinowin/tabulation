import { test, expect } from '@playwright/test';

const maxBytes = 2 * 1024 * 1024;

async function selectLargePhoto(page, type) {
    // Generate the fixture in the browser so Playwright does not serialize a 60 MB input.
    const bytes = await page.locator('#image').evaluate(async (input, type) => {
        const canvas = document.createElement('canvas');
        canvas.width = 3840;
        canvas.height = 4096;
        const ctx = canvas.getContext('2d');
        const pixels = ctx.createImageData(canvas.width, canvas.height);
        const words = new Uint32Array(pixels.data.buffer);
        for (let i = 0; i < words.length; ++i) words[i] = Math.random() * 4294967296;
        ctx.putImageData(pixels, 0, 0);
        const blob = await new Promise(resolve => canvas.toBlob(resolve, type, 0.95));
        canvas.width = canvas.height = 0;
        const transfer = new DataTransfer();
        transfer.items.add(new File([blob], type === 'image/png' ? 'portrait.png' : 'portrait.jpg', { type }));
        input.files = transfer.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
        return blob.size;
    }, type);
    expect(bytes).toBeGreaterThan(type === 'image/png' ? 50 * 1024 * 1024 : maxBytes);
    await expect(page.locator('#photo-status')).toContainText('Photo ready', { timeout: 30000 });
    const prepared = await page.locator('#image').evaluate(async input => {
        const file = input.files[0];
        const image = await createImageBitmap(file);
        const result = { bytes: file.size, width: image.width, height: image.height };
        image.close();
        return result;
    });
    expect(prepared.bytes).toBeLessThanOrEqual(maxBytes);
    expect(prepared.width / prepared.height).toBeCloseTo(3840 / 4096, 2);
    expect(prepared.height).toBeLessThanOrEqual(2048);
    await expect(page.locator('#submitBtn')).toBeEnabled();
}

test('large contestant photos are resized before both create and update', async ({ page }) => {
    test.setTimeout(120000);
    await page.goto('/superadmin');
    await page.locator('#sa_email').fill('superadmin@example.test');
    await page.locator('#sa_password').fill('browser-test-only');
    await page.locator('#sa-submit-btn').click();
    await page.waitForURL('**/admin/dashboard');
    await page.goto('/contestants/create?event_id=2');
    await page.locator('#name').fill('Photo Browser Test');
    await page.locator('#number').fill('101');
    await page.locator('#image').setInputFiles({ name: 'invalid.png', mimeType: 'image/png', buffer: Buffer.alloc(maxBytes + 1) });
    await expect(page.locator('#photo-status')).toContainText('could not be resized');
    await expect(page.locator('#submitBtn')).toBeDisabled();
    await page.locator('#clear-photo').click();
    await expect(page.locator('#submitBtn')).toBeEnabled();
    await page.locator('#image').setInputFiles({ name: 'corrupt.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('invalid') });
    await page.locator('#submitBtn').click();
    await expect(page.locator('#photo-status')).toContainText('Please select a valid');
    await expect(page.locator('#name')).toHaveValue('Photo Browser Test');
    await expect(page.locator('#number')).toHaveValue('101');
    await selectLargePhoto(page, 'image/png');
    await page.locator('#submitBtn').click();
    await expect(page.locator('.alert-success')).toContainText('Contestant created successfully.');
    const editUrl = await page.locator('tr').filter({ hasText: 'Photo Browser Test' })
        .locator('a[href*="/contestants/"][href$="/edit"]').getAttribute('href');
    await page.goto(editUrl);
    await selectLargePhoto(page, 'image/jpeg');
    await page.locator('#submitBtn').click();
    await expect(page.locator('.alert-success')).toContainText('Contestant updated successfully.');
});
