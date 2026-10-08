import { test, expect } from '@playwright/test';

/**
 * OpenStreetMap rendering.
 *
 * These exist because "the migration is done" cannot be claimed from unit
 * tests: they prove the server returns the right configuration, not that a
 * tile ever painted. Tile loading is deliberately NOT asserted against the
 * public OSM server — a test that needs the internet fails for reasons that
 * have nothing to do with this code.
 */

/**
 * The map lives behind a list/map toggle, so every map assertion has to switch
 * to it first. Livewire re-renders on click, hence the wait for the container
 * rather than a fixed timeout.
 */
async function openMapView(page, path = '/en/booking') {
    await page.goto(path);
    await page.getByRole('button', { name: /Map View|عرض الخريطة/ }).click();
    await page.locator('#trip-map').waitFor({ state: 'visible' });
}

test.describe('OpenStreetMap', () => {
    test('booking search renders a Leaflet map with OSM attribution', async ({ page }) => {
        await openMapView(page);

        // Leaflet's own container class: present only if Leaflet initialised.
        const map = page.locator('#trip-map.leaflet-container');
        await expect(map).toBeVisible();

        // Required by ODbL, and the thing most likely to be dropped by accident.
        await expect(page.locator('.leaflet-control-attribution')).toContainText('OpenStreetMap');
    });

    test('no Google Maps request is made', async ({ page }) => {
        const googleRequests = [];

        page.on('request', (request) => {
            if (/googleapis\.com|maps\.google\.com/.test(request.url())) {
                googleRequests.push(request.url());
            }
        });

        await openMapView(page);
        await page.waitForTimeout(1500);

        expect(googleRequests, `browser called Google: ${googleRequests.join(', ')}`).toEqual([]);
    });

    test('the page carries tile config but no API key', async ({ page }) => {
        await page.goto('/en/booking');

        const config = await page.evaluate(() => window.TransitXMapConfig);

        expect(config.tileUrl).toContain('tile');
        expect(config.tileAttribution).toContain('OpenStreetMap');
        expect(config.geocodeUrl).toContain('/maps/geocode');
        // No credential of any kind reaches the browser.
        expect(JSON.stringify(config)).not.toMatch(/key|secret|token/i);
    });

    test('map controls work and the map is usable on a phone', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await openMapView(page);

        const map = page.locator('#trip-map.leaflet-container');
        await expect(map).toBeVisible();

        // Zoom controls are Leaflet's, and prove the instance is interactive.
        await expect(page.locator('.leaflet-control-zoom-in')).toBeVisible();

        const box = await map.boundingBox();
        expect(box.width).toBeLessThanOrEqual(390);
    });

    test('the map renders in Arabic RTL too', async ({ page }) => {
        await openMapView(page, '/ar/booking');

        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expect(page.locator('#trip-map.leaflet-container')).toBeVisible();
        await expect(page.locator('.leaflet-control-attribution')).toContainText('OpenStreetMap');
    });
});
