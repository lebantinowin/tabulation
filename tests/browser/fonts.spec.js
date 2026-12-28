import { expect, test } from '@playwright/test';

test('Poppins loads when the app is served from a subdirectory', async ({ page }) => {
    // Serve the built stylesheet and fonts under the same prefix as XAMPP.
    const prefix = '/tabulation/public';
    await page.route('**/build/assets/**', async route => {
        const url = new URL(route.request().url());
        if (!url.pathname.startsWith(prefix + '/')) {
            return route.abort();
        }
        url.pathname = url.pathname.slice(prefix.length);
        await route.fulfill({ response: await route.fetch({ url: url.href }) });
    });
    await page.route('**/', async route => {
        const response = await route.fetch();
        const html = (await response.text()).replaceAll('/build/assets/', prefix + '/build/assets/');
        await route.fulfill({ response, body: html });
    });
    await page.goto('/');
    await expect(page.locator('body')).toHaveCSS('font-family', /^Poppins/);
    await expect(page.locator('#otp_0')).toHaveCSS('font-family', /^Poppins/);
    await expect(page.locator('#btnLogin')).toHaveCSS('font-family', /^Poppins/);
    const fonts = await page.evaluate(async () => {
        await document.fonts.ready;
        return Array.from(document.fonts)
            .filter(face => face.family === 'Poppins' && face.status === 'loaded')
            .map(face => face.weight);
    });
    expect(fonts).toContain('400');
    expect(fonts).toContain('700');
});
