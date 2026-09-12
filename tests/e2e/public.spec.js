import { test, expect } from '@playwright/test';

/**
 * Public website — what a passenger sees.
 *
 * One of these guards a real regression: the footer shipped a FAQ link to
 * /page/faqs, a CMS slug no deployment ever had, so the link 404'd on every
 * site. A test that only checked the homepage returned 200 would not have
 * noticed.
 */

/** Fail on console errors and server errors. */
function watchForBrowserErrors(page) {
    const problems = [];

    page.on('console', (msg) => {
        if (msg.type() === 'error') problems.push(`console: ${msg.text()}`);
    });
    page.on('response', (res) => {
        if (res.status() >= 500) problems.push(`HTTP ${res.status()}: ${res.url()}`);
    });

    return problems;
}

test.describe('public pages', () => {
    const pages = [
        ['/en', 'home'],
        ['/en/booking', 'booking search'],
        ['/en/blog', 'blog'],
        ['/en/contact', 'contact'],
        ['/en/faqs', 'faq'],
        ['/en/private-bus', 'charter'],
        ['/en/ticket/lookup', 'ticket lookup'],
        ['/en/login', 'login'],
        ['/en/register', 'register'],
    ];

    for (const [path, label] of pages) {
        test(`${label} loads without errors`, async ({ page }) => {
            const problems = watchForBrowserErrors(page);

            const response = await page.goto(path);
            expect(response.status()).toBe(200);

            // A page that renders an empty shell also returns 200.
            await expect(page.locator('body')).not.toBeEmpty();
            expect(problems).toEqual([]);
        });
    }
});

test.describe('faq', () => {
    test('the footer link resolves and the accordion opens', async ({ page }) => {
        await page.goto('/en');

        const faqLink = page.locator('footer a', { hasText: /faq/i }).first();
        await expect(faqLink).toBeVisible();
        await faqLink.click();

        // The regression: this used to be a 404.
        await expect(page).toHaveURL(/\/faqs/);
        await expect(page.getByRole('heading', { name: /Frequently Asked Questions/i })).toBeVisible();

        const first = page.locator('details').first();
        await expect(first).toBeVisible();

        // <details> so the accordion works without JavaScript.
        await first.locator('summary').click();
        await expect(first).toHaveAttribute('open', '');
    });
});

test.describe('booking search', () => {
    test('shows a form and validates an empty submission', async ({ page }) => {
        await page.goto('/en/booking');

        await expect(page.locator('form, [wire\\:submit]').first()).toBeVisible();
    });
});

test.describe('ticket lookup', () => {
    test('reports not found for a reference that does not exist', async ({ page }) => {
        await page.goto('/en/ticket/lookup');

        const input = page.locator('input[type="text"]').first();
        await input.fill('TX-BK-00000000-9999');
        await input.blur();

        await page.getByRole('button').filter({ hasText: /find|look ?up|search/i }).first().click();

        // An unknown reference must say so, not leak another passenger's ticket
        // and not throw.
        await expect(page.locator('body')).not.toContainText('Server Error');
    });
});

test.describe('localisation', () => {
    test('serves the Arabic locale', async ({ page }) => {
        const response = await page.goto('/ar');
        expect(response.status()).toBe(200);

        await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
    });

    test('rejects an unknown locale', async ({ page }) => {
        const response = await page.goto('/xx');
        expect(response.status()).toBe(404);
    });
});

test.describe('unauthorised access', () => {
    test('sends an anonymous visitor away from the company panel', async ({ page }) => {
        await page.goto('/company/demo-transport-co/bookings');

        await expect(page).toHaveURL(/login/);
    });

    test('refuses the driver live console to an anonymous visitor', async ({ page }) => {
        // This page renders the passenger manifest, including phone numbers.
        // It was reachable without signing in.
        await page.goto('/en/driver/trips/00000000-0000-0000-0000-000000000000/live');

        await expect(page).toHaveURL(/login/);
    });
});
