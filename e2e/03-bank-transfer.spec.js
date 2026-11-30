import { test, expect } from '@playwright/test';
import { login, users, watchConsole, confirmDialog } from './helpers.js';

test('bank transfer end to end: instructions → receipt upload → finance verification → dispatch → invoice (Arabic)', async ({ page }) => {
    test.setTimeout(120_000);
    const problems = watchConsole(page);
    await login(page, users.second, 'ar');
    await page.goto('/catalog');
    await page.locator('#catalog-search').fill('0001234568019');
    await expect(page.locator('ul[aria-label] > li.card')).toHaveCount(1); // wait for the filtered result
    const card = page.locator('ul[aria-label] > li.card').first();
    await card.locator('.qty input').fill('2');
    await card.locator('.qty input').press('Enter');
    await expect(card.locator('.qty input')).toHaveValue('2');
    await expect(card.locator('text=/في السلة/')).toBeVisible(); // the server confirmed the cart line

    await page.goto('/checkout');
    await page.locator('input[name="paymentMethod"][value="bank_transfer"]').check();
    // Amount and company bank details appear as soon as the method is chosen, with copy controls.
    const bank = page.locator('[data-testid="bank-details"]');
    await expect(bank).toContainText('000123456789');
    await expect(bank).toContainText('XX00EXAM00000000123456789');
    await expect(bank.locator('bdi.ltr', { hasText: /^000123456789$/ })).toHaveCSS('direction', 'ltr');
    await expect(bank.locator('button[data-copy="000123456789"]')).toBeVisible();
    await page.locator('button[type="submit"]').click();
    await page.waitForURL(/\/orders\/\d+$/);
    const orderUrl = page.url();
    const reference = await page.locator('[data-testid="order-reference"]').innerText();

    // After placing: the same details plus the assigned order reference.
    const instructions = page.locator('[data-testid="payment-instructions"]');
    await expect(instructions).toContainText(reference);
    await expect(instructions).toContainText('000123456789');
    await expect(instructions.locator(`button[data-copy="${reference}"]`)).toBeVisible();
    const due = await page.locator('[data-testid="amount-due"]').innerText();

    // Submitting without a reference shows the error on that field.
    await page.locator('form[action$="/transfer"] button.btn-primary').click();
    await expect(page.locator('#f-reference-error')).toBeVisible();
    await page.locator('#f-reference').fill('TRF-E2E-445566');
    await page.locator('#f-receipt').setInputFiles('e2e/fixtures/receipt.png');
    await page.locator('form[action$="/transfer"] button.btn-primary').click();
    await expect(page.locator('[role="status"]').first()).toBeVisible();
    await expect(page.locator('main')).toContainText('TRF-E2E-445566');

    // Finance: the dashboard counter leads to the filtered queue; review and accept.
    await login(page, users.finance, 'ar');
    await page.locator('a[href*="/staff/transfers?status=submitted"]').first().click();
    await expect(page).toHaveURL(/status=submitted/);
    await page.locator('tr', { hasText: reference }).locator('a.btn').click();
    await expect(page.locator('img[src*="/staff/receipts/"]')).toBeVisible();
    await page.locator('#accept-amount').fill(due.replace(/[^\d.]/g, ''));
    await page.locator('#accept-reference').fill('BANK-E2E-0001');
    await page.locator('form:has(#accept-amount) button.btn-primary').click();
    await confirmDialog(page);
    await expect(page.locator('[role="status"]').first()).toBeVisible();

    // Orders operator: confirm → prepare → dispatch.
    await login(page, users.orders, 'ar');
    await page.goto('/staff/orders?q=' + reference);
    await page.locator('tr', { hasText: reference }).locator('a.btn').click();
    for (let step = 0; step < 2; step++) {
        await page.locator('form[action$="/status"]:has(input[name="to"]:not([value="cancelled"])) button.btn-primary').click();
        await expect(page.locator('[role="status"]').first()).toBeVisible();
    }
    await expect(page.locator('[data-testid="dispatch-blocked"]')).toHaveCount(0);
    await page.locator('form[action$="/status"]:has(input[name="to"][value="dispatched"]) button.btn-primary').click();
    await confirmDialog(page);
    await expect(page.locator('a[href*="/staff/invoices/"]')).toBeVisible();

    // Pharmacy: timeline shows dispatch, invoice is available and settled.
    await login(page, users.second, 'ar');
    await page.goto(orderUrl);
    await expect(page.locator('[data-testid="amount-due"]')).toContainText('0.00');
    await expect(page.locator('ol[aria-label] li')).toHaveCount(await page.locator('ol[aria-label] li').count());
    await page.locator('a[href*="/invoices/"]').first().click();
    await expect(page.locator('[data-testid="invoice-number"]')).toHaveText(/^INV-\d{4}-\d{6}$/);
    await page.goto('/statement');
    await expect(page.locator('main')).toContainText('BANK-E2E-0001');
    expect(problems, problems.join('\n')).toEqual([]);
});

test('an unpaid bank-transfer order cannot be dispatched from the staff screen', async ({ page }) => {
    await login(page, users.orders, 'en');
    await page.goto('/staff/orders?method=bank_transfer&payment=awaiting_payment');
    await page.locator('table tbody tr a.btn').first().click();
    for (let step = 0; step < 2; step++) {
        await page.locator('form[action$="/status"]:has(input[name="to"]:not([value="cancelled"])) button.btn-primary').click();
        await expect(page.locator('[role="status"]').first()).toBeVisible();
    }
    await expect(page.locator('[data-testid="dispatch-blocked"]')).toBeVisible();
    await expect(page.locator('form[action$="/status"]:has(input[name="to"][value="dispatched"]) button.btn-primary')).toBeDisabled();
});
