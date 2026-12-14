import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

const prefix = 'browser-' + Date.now();
const password = process.env.LIBRARY_TEST_PASSWORD;

async function signIn(page, role) {
    await page.goto('/login');
    await page.getByLabel('Email', { exact: true }).fill(role === 'Admin' ? process.env.LIBRARY_TEST_ADMIN_EMAIL : `${prefix}-${role.toLowerCase()}@example.org`);
    await page.getByLabel('LibraLoan password').fill(password);
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    const home = { Admin: '/admin/audit', Librarian: '/desk' }[role] || '/catalog';
    await expect(page).toHaveURL(new RegExp(home + '$'));
    await expect(page.locator('.role')).toHaveText(role);
}

test.beforeAll(async ({ browser, baseURL }) => {
    if (!password || !process.env.LIBRARY_TEST_ADMIN_EMAIL) {
        throw new Error('Set LIBRARY_TEST_ADMIN_EMAIL and LIBRARY_TEST_PASSWORD for a disposable test database.');
    }
    const context = await browser.newContext({ baseURL, ignoreHTTPSErrors: true });
    try {
        const page = await context.newPage();
        await signIn(page, 'Admin');
        for (const role of ['Student', 'Staff', 'Librarian']) {
            await page.goto('/admin/accounts/create');
            await page.getByLabel('Name', { exact: true }).fill(role);
            await page.getByLabel('Email', { exact: true }).fill(`${prefix}-${role.toLowerCase()}@example.org`);
            await page.getByLabel('Role', { exact: true }).selectOption(role.toLowerCase());
            await page.getByLabel('LibraLoan password').fill(password);
            await page.getByLabel('Confirm password').fill(password);
            await page.getByRole('button', { name: 'Save account' }).click();
            await expect(page).toHaveURL(/\/admin\/accounts$/);
        }
    } finally {
        await context.close();
    }
});

async function api(page, path, data) {
    const token = await page.locator('input[name="_token"]').first().inputValue();
    return page.request.post(path, {
        headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        data,
    });
}

test('mobile member navigates the catalog with no automatically detected WCAG AA violations', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 780 });
    await signIn(page, 'Student');
    await page.getByRole('searchbox').fill('Algorithms');
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByRole('link', { name: 'Algorithms in the Wild' }).click();
    await expect(page.getByRole('heading', { name: 'Algorithms in the Wild' })).toBeVisible();
    await page.getByRole('button', { name: 'Save to reading list' }).click();
    await page.getByRole('link', { name: 'Reading list', exact: true }).click();
    await expect(page.getByRole('link', { name: 'Algorithms in the Wild' })).toBeVisible();
    const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(result.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(360);
});

test('separate members scanning a single barcode get one loan and one conflict', async ({ browser, baseURL }) => {
    const contexts = await Promise.all(['desk', 'student', 'staff'].map(() => browser.newContext({ baseURL, ignoreHTTPSErrors: true })));
    try {
        const [desk, student, staff] = await Promise.all(contexts.map(context => context.newPage()));
        await signIn(desk, 'Librarian');
        await signIn(student, 'Student');
        await signIn(staff, 'Staff');
        const barcode = `RACE-${Date.now()}`;
        const title = await api(desk, '/api/admin/titles', { title: barcode, author: 'Synthetic User', subject: 'Testing', type: 'book' });
        expect(title.ok()).toBeTruthy();
        const { id } = await title.json();
        expect((await api(desk, `/api/admin/titles/${id}/copies`, { barcode })).ok()).toBeTruthy();
        const results = await Promise.all([api(student, '/api/loans', { barcode }), api(staff, '/api/loans', { barcode })]);
        expect(results.map(response => response.status()).sort()).toEqual([201, 409]);
        expect((await api(desk, '/api/loans/return-barcode', { barcode })).ok()).toBeTruthy();
    } finally {
        await Promise.all(contexts.map(context => context.close()));
    }
});

test('member places a hold in three screens and can collect after a barcode return', async ({ browser, baseURL }) => {
    const contexts = await Promise.all(['desk', 'student', 'staff'].map(() => browser.newContext({ baseURL, ignoreHTTPSErrors: true })));
    try {
        const [desk, student, staff] = await Promise.all(contexts.map(context => context.newPage()));
        await signIn(desk, 'Librarian');
        await signIn(student, 'Student');
        await signIn(staff, 'Staff');
        const barcode = `HOLD-${Date.now()}`;
        const name = `Hold workflow ${barcode}`;
        const created = await api(desk, '/api/admin/titles', { title: name, author: 'Synthetic User', subject: 'Testing', type: 'book' });
        expect(created.ok()).toBeTruthy();
        const { id } = await created.json();
        expect((await api(desk, `/api/admin/titles/${id}/copies`, { barcode })).ok()).toBeTruthy();
        expect((await api(student, '/api/loans', { barcode })).status()).toBe(201);

        await staff.getByRole('searchbox').fill(barcode);
        await staff.getByRole('button', { name: 'Search', exact: true }).click();
        await staff.getByRole('link', { name, exact: true }).click();
        await staff.getByRole('button', { name: 'Place hold', exact: true }).click();
        const hold = staff.locator('article').filter({ has: staff.getByRole('heading', { name, exact: true }) });
        await expect(hold.getByText('Queue position 1', { exact: true })).toBeVisible();

        const returns = desk.locator('section').filter({ has: desk.getByRole('heading', { name: 'Barcode return' }) });
        await returns.getByLabel('Copy barcode').fill(barcode);
        await returns.getByRole('button', { name: 'Return copy' }).click();
        await expect(desk.getByRole('status')).toContainText('Copy returned.');

        await staff.reload();
        await expect(hold.getByText('Ready for pickup', { exact: true })).toBeVisible();
        await hold.getByRole('button', { name: 'Collect copy' }).click();
        await expect(hold.getByText('Collected', { exact: true })).toBeVisible();
        expect((await api(desk, '/api/loans/return-barcode', { barcode })).ok()).toBeTruthy();
    } finally {
        await Promise.all(contexts.map(context => context.close()));
    }
});
