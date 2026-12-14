import { chromium } from '@playwright/test';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const baseURL = process.env.LIBRARY_TEST_URL || 'http://127.0.0.1:8000';
const browser = await chromium.launch({ channel: process.env.LIBRARY_CHROME_CHANNEL || undefined });
try {
    const context = await browser.newContext({ ignoreHTTPSErrors: true });
    const page = await context.newPage();
    await page.goto(baseURL + '/login');
    await page.getByLabel('Email', { exact: true }).fill(process.env.LIBRARY_TEST_EMAIL || '');
    await page.getByLabel('LibraLoan password').fill(process.env.LIBRARY_TEST_PASSWORD || '');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await page.waitForURL(baseURL + '/catalog');
    const cookies = await context.cookies(baseURL);
    const cookie = cookies.find(value => /[-_]session$/.test(value.name));
    if (!cookie) {
        throw new Error('No library session was issued.');
    }
    const result = spawnSync('k6', ['run', fileURLToPath(new URL('./catalog.k6.js', import.meta.url))], {
        env: { ...process.env, LIBRARY_TEST_URL: baseURL, LIBRARY_SESSION_COOKIE: `${cookie.name}=${cookie.value}` },
        stdio: 'inherit',
    });
    process.exitCode = result.status ?? 1;
} finally {
    await browser.close();
}
