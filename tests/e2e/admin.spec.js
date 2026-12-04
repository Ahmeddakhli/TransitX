import { test, expect } from '@playwright/test';

/**
 * Company panel — the screens an operator actually works in.
 *
 * Each test asserts the page *contains what it should*, not merely that it
 * returned 200. A blank page returns 200 too, which is exactly how four View
 * screens shipped rendering nothing at all.
 */

const CREDENTIALS = {
    email: process.env.E2E_EMAIL ?? 'demo@transitx.test',
    password: process.env.E2E_PASSWORD ?? 'password',
};

const TENANT = process.env.E2E_TENANT ?? 'demo-transport-co';

/**
 * Land on the dashboard using the session saved by auth.setup.js.
 *
 * Logging in per test made the suite flaky against a single-threaded dev
 * server for reasons unrelated to the application.
 */
async function signIn(page) {
    await page.goto(`/company/${TENANT}`);
    await expect(page).toHaveURL(new RegExp(`/company/${TENANT}`), { timeout: 20_000 });
}

/** Fail the test on any console error or failed request. */
function watchForBrowserErrors(page) {
    const problems = [];

    page.on('console', (msg) => {
        if (msg.type() === 'error') problems.push(`console: ${msg.text()}`);
    });
    page.on('requestfailed', (req) => {
        problems.push(`request failed: ${req.url()}`);
    });
    page.on('response', (res) => {
        if (res.status() >= 500) problems.push(`HTTP ${res.status()}: ${res.url()}`);
    });

    return problems;
}

test.describe('authentication', () => {
    test('rejects a wrong password', async ({ browser }) => {
        // A fresh context: the saved session would skip the login form.
        const context = await browser.newContext({ storageState: undefined });
        const page = await context.newPage();

        await page.goto('/company/login');
        await page.locator('input[type="email"]').fill(CREDENTIALS.email);
        await page.locator('input[type="password"]').fill('definitely-not-the-password');
        await page.locator('form button[type="submit"]').first().click();

        // Still on the login screen, with a visible complaint.
        await expect(page).toHaveURL(/login/);
        // Arabic-first, so match the Arabic message or the English fallback.
        await expect(page.locator('body')).toContainText(
            /credentials|match our records|incorrect|بيانات|صحيحة|تطابق/i,
        );

        await context.close();
    });

    test('signs in and reaches the dashboard', async ({ page }) => {
        await signIn(page);
        // The dashboard heading is Arabic by default.
        await expect(page.locator('h1').first()).toBeVisible();
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    });

    test('keeps a company admin out of the platform panel', async ({ page }) => {
        await signIn(page);

        const response = await page.goto('/admin');

        expect(response.status()).toBe(403);
    });
});

test.describe('dashboard', () => {
    test('shows the operating figures and renders its charts', async ({ page }) => {
        const problems = watchForBrowserErrors(page);
        await signIn(page);

        // The dashboard was empty before this work; these are the BUS365
        // figures it is supposed to carry, rendered in Arabic.
        await expect(page.locator('body')).toContainText('رحلات اليوم');
        await expect(page.locator('body')).toContainText('إيرادات اليوم');
        await expect(page.locator('body')).toContainText('ركاب غير نشطين');

        // Both charts must actually mount, not just have their headings.
        await expect(page.locator('canvas')).toHaveCount(2);

        expect(problems).toEqual([]);
    });
});

test.describe('tickets', () => {
    test('lists tickets with money formatted from piastres', async ({ page }) => {
        await signIn(page);
        await page.goto(`/company/${TENANT}/bookings`);

        await expect(page.locator('h1').first()).toBeVisible();

        const rows = page.locator('.fi-ta-table tbody tr');
        await expect(rows.first()).toBeVisible();

        // Integer piastres must reach the screen as a decimal amount, never as
        // a raw integer or a float artefact like 550.00000001.
        await expect(page.locator('.fi-ta-table tbody')).toContainText(/\d+\.\d{2} EGP/);
    });

    test('opens ticket details without blanking or erroring', async ({ page }) => {
        const problems = watchForBrowserErrors(page);
        await signIn(page);
        await page.goto(`/company/${TENANT}/bookings`);

        // The row action is labelled in Arabic; select it structurally.
        await page.locator('.fi-ta-table tbody tr').first().locator('a').last().click();

        // The regression this guards: a date entry using default('—') fed the
        // em dash to the formatter and returned 500.
        // Arabic labels from the ticket infolist.
        await expect(page.locator('body')).toContainText('رقم المرجع');
        await expect(page.locator('body')).toContainText('الدفع');
        await expect(page.locator('body')).not.toContainText('Server Error');

        expect(problems).toEqual([]);
    });

    test('filters tickets by status', async ({ page }) => {
        await signIn(page);
        await page.goto(`/company/${TENANT}/bookings`);

        // Scoped to the table: an unscoped icon-button selector matches the
        // sidebar toggle, which is hidden at desktop width.
        const filterTrigger = page.locator('.fi-ta-header-ctn button, .fi-ta-filters-trigger').first();
        await expect(filterTrigger).toBeVisible();
        await filterTrigger.click();

        // The filter panel carries the status options.
        await expect(page.locator('body')).toContainText(/الحالة|Status/i);
    });
});

test.describe('passengers', () => {
    test('lists passengers and opens one with its booking history', async ({ page }) => {
        const problems = watchForBrowserErrors(page);
        await signIn(page);
        await page.goto(`/company/${TENANT}/passengers`);

        await expect(page.locator('h1').first()).toBeVisible();
        // The row action is labelled in Arabic; select it structurally.
        await page.locator('.fi-ta-table tbody tr').first().locator('a').last().click();

        await expect(page.locator('body')).toContainText('سجل الحجوزات');

        expect(problems).toEqual([]);
    });
});

test.describe('settings', () => {
    test('saves a setting and reflects it on the public site', async ({ page }) => {
        await signIn(page);
        await page.goto(`/company/${TENANT}/settings`);

        await expect(page.locator('body')).toContainText('اسم الموقع');

        const field = page.locator('input[id*="site_name"]');
        // Scoped to the settings form: the page also contains the panel's
        // global search form, whose submit button would otherwise match.
        const save = page.locator('form:has(input[id*="site_name"]) button[type="submit"]');

        // The suite runs against a real database; put the operator's name
        // back afterwards rather than leaving "E2E Lines …" on their site.
        const original = await field.inputValue();
        const name = `E2E Lines ${Date.now()}`;

        try {
            await field.fill(name);
            // Livewire binds on change; blur before submitting.
            await field.blur();
            await save.click();

            await expect(page.locator('body')).toContainText(/Settings saved|تم حفظ/i);

            // The setting must actually drive the public site, not just persist.
            await page.goto('/en');
            await expect(page.locator('footer')).toContainText(name);
        } finally {
            await page.goto(`/company/${TENANT}/settings`);
            await field.fill(original);
            await field.blur();
            await save.click();
            await expect(page.locator('body')).toContainText(/Settings saved|تم حفظ/i);
        }
    });
});

test.describe('navigation', () => {
    // Arabic headings: the panel is Arabic-first, so asserting English here
    // would be asserting a regression.
    const screens = [
        ['trips', 'الرحلات'],
        ['vehicles', 'الحافلات'],
        ['drivers', 'السائقون'],
        ['routes', 'خطوط السير'],
        ['stations', 'المحطات'],
        ['employees', 'الموظفون'],
        ['sales-agents', 'مندوبو المبيعات'],
        ['reports', 'التقارير'],
        ['counter-sales', 'مبيعات الشباك'],
        ['analytics', 'التحليلات'],
        ['operations', 'العمليات المباشرة'],
        ['support-cases', 'طلبات الدعم'],
    ];

    for (const [slug, heading] of screens) {
        test(`opens ${slug} cleanly`, async ({ page }) => {
            const problems = watchForBrowserErrors(page);
            await signIn(page);

            const response = await page.goto(`/company/${TENANT}/${slug}`);
            expect(response.status()).toBe(200);

            await expect(page.locator('body')).toContainText(heading);
            expect(problems).toEqual([]);
        });
    }
});
