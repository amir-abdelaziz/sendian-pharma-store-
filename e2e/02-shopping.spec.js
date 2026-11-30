import { test, expect } from '@playwright/test';
import { login, users, watchConsole } from './helpers.js';

const text = {
    ar: { cod: 'الدفع عند الاستلام', inStock: 'متوفر' },
    en: { cod: 'Cash on delivery', inStock: 'In stock' },
};

for (const locale of ['ar', 'en']) {
    test(`repeat purchase: barcode search → quantity → cart → checkout (COD) → order tracking — ${locale}`, async ({ page }) => {
        const problems = watchConsole(page);
        await login(page, users.buyer, locale);
        await page.goto('/catalog');
        await expect(page.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');

        // Exact barcode search narrows to one product.
        await page.locator('#catalog-search').fill('0001234567913');
        await expect(page.locator('ul[aria-label] > li.card')).toHaveCount(1);
        const card = page.locator('ul[aria-label] > li.card').first();
        await expect(card.locator('bdi.ltr', { hasText: '0001234567913' })).toBeVisible();
        await expect(card.locator('bdi', { hasText: '16.50 XTS' })).toBeVisible();

        // Fast quantity controls: plus twice, then type a number.
        const before = Number(await page.locator('[data-testid="cart-count"]').innerText());
        await card.locator('.qty button').nth(1).click();
        await expect(card.locator('.qty input')).toHaveValue('1');
        await card.locator('.qty button').nth(1).click();
        await expect(card.locator('.qty input')).toHaveValue('2');
        await card.locator('.qty input').fill('5');
        await card.locator('.qty input').press('Enter');
        await expect(card.locator('.qty input')).toHaveValue('5');
        await expect(page.locator('[data-testid="cart-count"]')).toHaveText(String(before + 1));

        // A negative quantity is refused with a message next to the control.
        await card.locator('.qty input').fill('-4');
        await card.locator('.qty input').press('Enter');
        await expect(card.locator('.field-error').first()).toBeVisible();

        // The cart persists across a full page load.
        await page.goto('/cart');
        const line = page.locator('li.card', { hasText: '0001234567913' });
        await expect(line.locator('.qty input')).toHaveValue('5');
        await expect(line.locator('bdi', { hasText: '82.50 XTS' })).toBeVisible();

        await page.locator('a[href$="/checkout"]').first().click();
        await expect(page).toHaveURL(/\/checkout$/);
        const total = await page.locator('[data-testid="order-total"]').innerText();
        await page.locator('input[name="paymentMethod"][value="cod"]').check();
        await page.locator('#order-note').fill(locale === 'ar' ? 'التسليم صباحاً من فضلكم' : 'Morning delivery please');
        await page.locator('button[type="submit"]').click();

        await page.waitForURL(/\/orders\/\d+$/);
        await expect(page.locator('[data-testid="order-reference"]')).toHaveText(/^SO-\d{4}-\d{6}$/);
        await expect(page.locator('[data-testid="order-total"]')).toHaveText(total);
        await expect(page.locator('main')).toContainText(text[locale].cod);
        await expect(page.locator('ol[aria-label] li')).toHaveCount(1); // timeline: placed
        await expect(page.locator('[role="status"]')).toBeVisible();
        // The cart no longer holds the ordered product.
        await page.goto('/cart');
        await expect(page.locator('li.card', { hasText: '0001234567913' })).toHaveCount(0);
        // Purchase history lists the new order first.
        await page.goto('/orders');
        await expect(page.locator('table tbody tr').first()).toContainText('SO-');
        expect(problems, problems.join('\n')).toEqual([]);
    });
}

test('a suspended pharmacy sees its status and history but no catalog (Arabic)', async ({ page }) => {
    await login(page, users.suspended, 'ar');
    await expect(page).toHaveURL(/\/account\/status$/);
    await expect(page.locator('.badge').first()).toHaveText('موقوف');
    await page.goto('/catalog');
    await expect(page).toHaveURL(/\/account\/status$/);
    await expect(page.locator('#pharmacy-nav a[href$="/catalog"]')).toHaveCount(0);
    await page.goto('/orders');
    await expect(page.locator('main h1')).toBeVisible();
});
