import { defineConfig, devices } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';

// With Reverb keys configured, both the company panel (Filament's Echo) and
// the tracking pages open a socket, and a missing server is a console error
// on every page. Start Reverb exactly when the app will try to reach it.
const reverbConfigured = existsSync('.env') && /^REVERB_APP_KEY=\S+/m.test(readFileSync('.env', 'utf8'));

/**
 * End-to-end tests against a real browser.
 *
 * These exist because two production defects in this project were invisible to
 * the PHP suite and surfaced only by opening a page: four View screens that
 * rendered blank, and an infolist date formatter that returned HTTP 500. A
 * request-level test asserts a controller returns 200; only a browser asserts
 * the page a person sees is not empty or broken.
 *
 * The suite drives its own server and seeds its own data, so it is runnable
 * from a clean checkout with no manual setup.
 */
export default defineConfig({
    testDir: './tests/e2e',
    // Serial: the tests share one seeded database, so parallel workers would
    // race each other's fixtures.
    workers: 1,
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    timeout: 30_000,
    expect: { timeout: 10_000 },

    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8123',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
    },

    projects: [
        // Signs in once; everything else reuses the saved session.
        { name: 'setup', testMatch: /auth\.setup\.js/ },
        {
            name: 'company',
            testMatch: /admin\.spec\.js/,
            dependencies: ['setup'],
            use: { ...devices['Desktop Chrome'], storageState: 'tests/e2e/.auth/company.json' },
        },
        {
            // The public site is anonymous by definition — no saved session.
            name: 'public',
            testMatch: /public\.spec\.js/,
            use: { ...devices['Desktop Chrome'] },
        },
        {
            // One joined marketplace journey: platform approval, public search,
            // guest operator-cash booking and company acceptance.
            name: 'marketplace',
            testMatch: /marketplace\\.spec\\.js/,
            use: { ...devices['Desktop Chrome'] },
        },
        {
            // Map rendering. Anonymous like the rest of the public site; kept
            // as its own project so a map failure is distinguishable from a
            // page failure in the report.
            name: 'maps',
            testMatch: /maps\.spec\.js/,
            use: { ...devices['Desktop Chrome'] },
        },
    ],

    // Reuse a server that is already up locally; start one in CI.
    webServer: process.env.E2E_BASE_URL
        ? undefined
        : [
            {
                command: 'php artisan serve --host=127.0.0.1 --port=8123',
                url: 'http://127.0.0.1:8123/up',
                reuseExistingServer: !process.env.CI,
                timeout: 60_000,
            },
            ...(reverbConfigured
                ? [{
                    command: 'php artisan reverb:start',
                    port: 8080,
                    reuseExistingServer: !process.env.CI,
                    timeout: 30_000,
                }]
                : []),
        ],
});
