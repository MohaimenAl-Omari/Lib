import { defineConfig } from '@playwright/test';

const baseURL = process.env.LIBRARY_TEST_URL || 'http://127.0.0.1:8000';
export default defineConfig({
    testDir: '.',
    workers: 1,
    use: {
        baseURL,
        ignoreHTTPSErrors: baseURL.startsWith('https://localhost:'),
        browserName: process.env.LIBRARY_BROWSER_NAME || 'chromium',
        channel: process.env.LIBRARY_CHROME_CHANNEL || undefined,
    },
});
