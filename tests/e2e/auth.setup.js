import { test as setup, expect } from '@playwright/test';

/**
 * Sign in once and save the session.
 *
 * Without this every test logs in again, which against a single-threaded
 * `artisan serve` turns into twenty sequential round trips and makes the suite
 * flaky for reasons that have nothing to do with the application.
 */
const STATE = 'tests/e2e/.auth/company.json';

setup('authenticate as a company admin', async ({ page }) => {
    await page.goto('/company/login');

    // Attribute selectors rather than getByLabel: Filament appends a required
    // marker to the visible label, so an exact label match never resolves.
    await page.locator('input[type="email"]').fill(process.env.E2E_EMAIL ?? 'demo@transitx.test');
    await page.locator('input[type="password"]').fill(process.env.E2E_PASSWORD ?? 'password');
    // Structural selector, not an English label: the panel is Arabic-first, so
    // the button reads "تسجيل الدخول".
    await page.locator('form button[type="submit"]').first().click();

    await expect(page).toHaveURL(
        new RegExp(`/company/${process.env.E2E_TENANT ?? 'demo-transport-co'}`),
        { timeout: 20_000 },
    );

    await page.context().storageState({ path: STATE });
});
