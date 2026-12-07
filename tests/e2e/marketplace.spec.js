import { test, expect } from '@playwright/test';

const ADMIN_EMAIL = process.env.E2E_PLATFORM_EMAIL ?? 'admin@transitx.test';
const ADMIN_PASSWORD = process.env.E2E_PLATFORM_PASSWORD ?? 'password';
const COMPANY_EMAIL = process.env.E2E_EMAIL ?? 'demo@transitx.test';
const COMPANY_PASSWORD = process.env.E2E_PASSWORD ?? 'password';
const TENANT = process.env.E2E_TENANT ?? 'demo-transport-co';

test('operator approval unlocks public search and an operator accepts a cash booking', async ({ browser }) => {
    test.setTimeout(90_000);
    const adminContext = await browser.newContext();
    const passengerContext = await browser.newContext();
    const companyContext = await browser.newContext();

    const admin = await adminContext.newPage();
    const passenger = await passengerContext.newPage();
    const company = await companyContext.newPage();

    const passengerName = 'Marketplace E2E Passenger';
    const uniqueSuffix = Date.now().toString().slice(-8);
    const email = `marketplace-e2e-${uniqueSuffix}@transitx.test`;
    const phone = `+2010${uniqueSuffix}`;

    try {
        // A pending operator must not publish its stations to public search.
        await passenger.goto('/en/booking');
        await expect(passenger.locator('#origin option')).toHaveCount(1);

        // Platform approval is an explicit action, not a demo-seed shortcut.
        await admin.goto('/admin/login');
        await admin.locator('input[type="email"]').fill(ADMIN_EMAIL);
        await admin.locator('input[type="password"]').fill(ADMIN_PASSWORD);
        await admin.locator('form button[type="submit"]').first().click();
        await expect(admin).toHaveURL(/\/admin(?:\/)?$/);

        await admin.goto('/admin/tenants');
        const tenantRow = admin.locator('.fi-ta-row').filter({ hasText: TENANT });
        await expect(tenantRow).toBeVisible();
        await tenantRow.getByRole('button', {
            name: /Review marketplace access|مراجعة اعتماد الشركة في السوق/i,
        }).click();

        const nativeDecision = admin.locator('select[name*="marketplace_status"]');
        if (await nativeDecision.count()) {
            await nativeDecision.last().selectOption('approved');
        } else {
            // Filament renders a native select in an accessible dialog. Use
            // Playwright's selectOption rather than clicking its hidden <option>.
            const decision = admin.getByRole('dialog').getByRole('combobox', { name: /Decision|القرار/i });
            await decision.selectOption('approved');
        }
        await admin.getByRole('button', { name: /Save review|حفظ المراجعة/i }).click();
        await expect(tenantRow).toContainText(/Approved|موافق|معتمد/i);

        // Public search can now see the reviewed operator's Cairo–Alexandria route.
        await passenger.setViewportSize({ width: 390, height: 844 });
        await passenger.reload();
        const origin = passenger.locator('#origin');
        const destination = passenger.locator('#destination');

        const originValue = await origin.locator('option').evaluateAll(options =>
            options.find(option => /cairo|القاهرة/i.test(option.textContent ?? '') && option.value !== '')?.value ?? '',
        );
        const destinationValue = await destination.locator('option').evaluateAll(options =>
            options.find(option => /alexandria|الإسكندرية|الاسكندرية/i.test(option.textContent ?? '') && option.value !== '')?.value ?? '',
        );

        expect(originValue).not.toBe('');
        expect(destinationValue).not.toBe('');
        await origin.selectOption(originValue);
        await destination.selectOption(destinationValue);

        // Use the seeded next-day trip so the test never depends on today's clock time.
        const minimumDate = await passenger.locator('#date').getAttribute('min');
        expect(minimumDate).not.toBeNull();
        const [year, month, day] = (minimumDate ?? '').split('-').map(Number);
        const travelDate = new Date(Date.UTC(year, month - 1, day + 1)).toISOString().slice(0, 10);
        await passenger.locator('#date').fill(travelDate);
        await passenger.getByRole('button', { name: /Search Trips|بحث الرحلات/i }).click();

        const tripCard = passenger.locator('[wire\\:click^="pickTrip"]').first();
        await expect(tripCard).toBeVisible();
        await tripCard.click();
        await expect(passenger).toHaveURL(/\/booking\/seats\//);

        await passenger.locator('button[wire\\:click^="selectSeat"]:not([disabled]):visible').first().click();
        await passenger.locator('button[wire\\:click="proceedToCheckout"]').click();
        await expect(passenger).toHaveURL(/\/booking\/checkout\//);

        await passenger.locator('#firstName').fill(passengerName);
        await passenger.locator('#lastName').fill('Flow');
        await passenger.locator('#email').fill(email);
        await passenger.locator('#phone').fill(phone);
        await passenger.locator('input[type="radio"][value="operator_cash"]').check();
        await passenger.locator('button[wire\\:click="submit"]').click();

        await expect(passenger).toHaveURL(/\/booking\/confirmation\//, { timeout: 20_000 });
        await expect(passenger.locator('body')).toContainText(/waiting for operator confirmation|pending|awaiting|في انتظار|معلق/i);

        // The operator accepts from its authenticated tenant panel.
        await company.goto('/company/login');
        await company.locator('input[type="email"]').fill(COMPANY_EMAIL);
        await company.locator('input[type="password"]').fill(COMPANY_PASSWORD);
        await company.locator('form button[type="submit"]').first().click();
        await expect(company).toHaveURL(new RegExp(`/company/${TENANT}`), { timeout: 20_000 });

        await company.goto(`/company/${TENANT}/bookings`);
        const bookingRow = company.locator('.fi-ta-row').filter({ hasText: passengerName });
        await expect(bookingRow).toBeVisible({ timeout: 20_000 });
        await bookingRow.getByRole('button', {
            name: /Accept booking request|قبول طلب الحجز/i,
        }).click();
        await company.getByRole('button', { name: /Confirm|تأكيد/i }).last().click();

        await expect(bookingRow).toContainText(/accepted|مقبول/i);
        await passenger.reload();
        await expect(passenger.locator('body')).not.toContainText(/pending|awaiting|معلق|بانتظار/i);
        await expect(passenger.locator('img[alt*="QR"], img[src^="data:image/svg+xml;base64"]')).toBeVisible();

        // Cancelling before the cash is collected must not create a refund debt.
        await company.goto(`/company/${TENANT}/bookings`);
        const confirmedRow = company.locator('.fi-ta-row').filter({ hasText: passengerName });
        await expect(confirmedRow).toBeVisible();
        await confirmedRow.getByRole('button', { name: /Cancel|إلغاء/i }).click();

        const cancelDialog = company.getByRole('dialog');
        await cancelDialog.getByLabel(/Reason|السبب/i).fill('E2E cancellation before cash collection');
        await cancelDialog.locator('form').getByRole('button').last().click();

        await expect(confirmedRow).toContainText(/Cancelled|ملغي/i);
        await expect(confirmedRow).not.toContainText(/Refund requested|استرداد مطلوب/i);

        await passenger.reload();
        await expect(passenger.locator('body')).toContainText(/Cancelled|ملغي/i);
    } finally {
        await Promise.allSettled([
            adminContext.close(),
            passengerContext.close(),
            companyContext.close(),
        ]);
    }
});
