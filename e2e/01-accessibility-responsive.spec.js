import { test, expect } from '@playwright/test';
import { login, setLocale, users, watchConsole, expectNoHorizontalOverflow } from './helpers.js';

const viewports = [
    { name: 'small mobile 320×640', width: 320, height: 640 },
    { name: 'tablet 768×1024', width: 768, height: 1024 },
    { name: 'desktop 1280×800', width: 1280, height: 800 },
];
const publicPages = ['/', '/login', '/register', '/forgot-password'];
const pharmacyPages = ['/account/status', '/account/profile', '/catalog', '/cart', '/checkout', '/orders', '/invoices', '/statement'];
const staffPages = ['/staff', '/staff/notifications', '/staff/pharmacies', '/staff/products', '/staff/products/create', '/staff/imports', '/staff/inventory', '/staff/inventory/movements',
    '/staff/orders', '/staff/transfers', '/staff/cod', '/staff/receivables', '/staff/finance-items', '/staff/exports', '/staff/settings/payment', '/staff/audit', '/staff/team'];

for (const locale of ['ar', 'en']) {
    for (const vp of viewports) {
        test(`layout holds without page-level horizontal scroll — ${locale} — ${vp.name}`, async ({ page }) => {
            test.setTimeout(180_000);
            const problems = watchConsole(page);
            await page.setViewportSize({ width: vp.width, height: vp.height });
            await setLocale(page, locale);
            for (const url of publicPages) {
                await page.goto(url);
                await expectNoHorizontalOverflow(page);
            }
            await login(page, users.buyer, locale);
            for (const url of pharmacyPages) {
                await page.goto(url);
                await expect(page.locator('main h1').first()).toBeVisible();
                await expectNoHorizontalOverflow(page);
            }
            // An order detail and an invoice (dense content).
            await page.goto('/orders');
            await page.locator('table a.btn').first().click();
            await expectNoHorizontalOverflow(page);
            await login(page, users.admin, locale);
            for (const url of staffPages) {
                await page.goto(url);
                await expect(page.locator('main h1').first()).toBeVisible();
                await expectNoHorizontalOverflow(page);
            }
            await page.goto('/staff/orders');
            await page.locator('table a.btn').first().click();
            await expectNoHorizontalOverflow(page);
            // Dense tables scroll inside their own region instead of the page.
            await page.goto('/staff/products');
            const wrap = page.locator('.table-wrap').first();
            await expect(wrap).toHaveCSS('overflow-x', 'auto');
            expect(problems, problems.join('\n')).toEqual([]);
        });
    }
}

test('mobile navigation, touch targets and mixed-direction content (Arabic, 320 px)', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await login(page, users.buyer, 'ar');
    await page.goto('/catalog');
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    // Menu is collapsed behind a labelled toggle.
    const toggle = page.locator('button[aria-controls="pharmacy-nav"]');
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(page.locator('#pharmacy-nav')).toBeHidden();
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('#pharmacy-nav a[href$="/orders"]')).toBeVisible();
    await toggle.click();
    // Quantity steppers are comfortable touch targets.
    const plus = page.locator('.qty button').nth(1);
    const box = await plus.boundingBox();
    expect(box.width).toBeGreaterThanOrEqual(44);
    expect(box.height).toBeGreaterThanOrEqual(40);
    // Barcodes and prices stay left-to-right inside the right-to-left page.
    const barcode = page.locator('bdi.ltr', { hasText: /^0001234\d+$/ }).first();
    await expect(barcode).toHaveCSS('direction', 'ltr');
    await expect(page.locator('bdi.ltr', { hasText: 'XTS' }).first()).toHaveCSS('direction', 'ltr');
    // Arabic text is actually rendered in Arabic.
    await expect(page.locator('main h1')).toHaveText('الكتالوج');
    // Phone number on the profile is LTR too.
    await page.goto('/account/profile');
    await expect(page.locator('#f-phone')).toHaveAttribute('dir', 'ltr');
});

test('keyboard flow, visible focus, and errors next to fields (English)', async ({ page }) => {
    const problems = watchConsole(page);
    await setLocale(page, 'en');
    // First Tab stop is the skip link; it moves focus to the main content.
    await page.keyboard.press('Tab');
    const skip = page.locator('a.skip-link');
    await expect(skip).toBeFocused();
    await expect(skip).toBeVisible();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/#main$/);

    // Submit the empty form with the keyboard only.
    await page.locator('#f-email').focus();
    const outline = await page.locator('#f-email').evaluate((el) => getComputedStyle(el).boxShadow + getComputedStyle(el).outlineStyle + getComputedStyle(el).borderColor);
    expect(outline).not.toBe('nonenone');
    await page.keyboard.press('Enter');
    const emailError = page.locator('#f-email-error');
    await expect(emailError).toBeVisible();
    await expect(page.locator('#f-email')).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#f-email')).toHaveAttribute('aria-describedby', /f-email-error/);
    await expect(page.locator('#f-password-error')).toBeVisible();
    await expect(page.locator('[role="alert"]').first()).toBeVisible();
    // The message sits directly under its field.
    const field = await page.locator('#f-email').boundingBox();
    const message = await emailError.boundingBox();
    expect(message.y).toBeGreaterThan(field.y);
    expect(message.y - (field.y + field.height)).toBeLessThan(40);

    // A recoverable error keeps what was typed.
    await page.locator('#f-email').fill('nakheel@pharmacy.test');
    await page.locator('#f-password').fill('wrong-password');
    await page.keyboard.press('Enter');
    await expect(page.locator('#f-email-error')).toBeVisible();
    await expect(page.locator('#f-email')).toHaveValue('nakheel@pharmacy.test');

    // Focus is visible on links and buttons when tabbing.
    await page.locator('#f-email').focus();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    const focused = page.locator(':focus');
    await expect(focused).toBeVisible();
    const style = await focused.evaluate((el) => getComputedStyle(el).outlineStyle);
    expect(style).not.toBe('none');
    expect(problems.filter((p) => !p.includes('422'))).toEqual([]);
});

test('destructive actions need a deliberate, keyboard-operable confirmation', async ({ page }) => {
    await login(page, users.second, 'en');
    await page.goto('/orders');
    // The newest order of this pharmacy is an unpaid bank-transfer order that can still be cancelled.
    await page.locator('table tbody tr').first().locator('a.btn').click();
    const cancel = page.locator('form[action$="/cancel"] button');
    await cancel.focus();
    await page.keyboard.press('Enter');
    const dialog = page.locator('#confirm-dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog.locator('[data-confirm-message]')).toContainText('This cannot be undone');
    // The safe choice has initial focus; Escape closes and nothing happened.
    await expect(dialog.locator('button[value="cancel"]')).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(cancel).toBeVisible();
    await expect(page.locator('main')).not.toContainText('The order was cancelled.');
    await page.reload();
    await expect(page.locator('form[action$="/cancel"] button')).toBeVisible();
});
