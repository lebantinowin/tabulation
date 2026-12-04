import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './tests/browser',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 60000,
    reporter: 'list',
    globalSetup: './scripts/browser-server.mjs',
    use: {
        baseURL: process.env.E2E_URL || `http://127.0.0.1:${process.env.E2E_PORT || 8010}`,
        channel: process.env.E2E_BROWSER_CHANNEL || 'chromium',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
});
