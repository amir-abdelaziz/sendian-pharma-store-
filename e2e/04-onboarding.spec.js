import { test, expect } from '@playwright/test';
import { login, setLocale, users, watchConsole, confirmDialog, lastVerificationLink, PASSWORD } from './helpers.js';

test('registration → staff notification → review → approval → email verification → shopping (Arabic)', async ({ page }) => {
    test.setTimeout(120_000);
    const problems = watchConsole(page);
    const email = `e2e-${Date.now()}@pharmacy.test`;
    await setLocale(page, 'ar');
    await page.goto('/register');

    // Submitting with a missing document comes back with the message on that field and the typed values kept.
    await page.locator('#f-email').fill(email);
    await page.locator('#f-password').fill(PASSWORD);
    await page.locator('#f-password_confirmation').fill(PASSWORD);
    await page.locator('#f-pharmacy_name').fill('صيدلية الاختبار الآلي');
    await page.locator('#f-contact_name').fill('مسؤول الاختبار');
    await page.locator('#f-phone').fill('+000 55 123 4567');
    await page.locator('#f-city').fill('مدينة تجريبية');
    await page.locator('#f-address_line').fill('شارع الاختبار 5');
    for (const type of ['commercial_registration', 'commercial_license', 'establishment_registration']) {
        await page.locator(`#f-documents-${type}`).setInputFiles('e2e/fixtures/document.pdf');
    }
    await page.locator('form[action$="/register"] button.btn-primary').click();
    await expect(page.locator('#f-documents-pharmacy_license-error')).toBeVisible();
    await expect(page.locator('#f-pharmacy_name')).toHaveValue('صيدلية الاختبار الآلي');
    await expect(page.locator('#f-phone')).toHaveValue('+000 55 123 4567');

    // Complete application: four documents + logo.
    await page.locator('#f-password').fill(PASSWORD);
    await page.locator('#f-password_confirmation').fill(PASSWORD);
    for (const type of ['commercial_registration', 'commercial_license', 'establishment_registration', 'pharmacy_license']) {
        await page.locator(`#f-documents-${type}`).setInputFiles('e2e/fixtures/document.pdf');
    }
    await page.locator('#f-logo').setInputFiles('e2e/fixtures/logo.png');
    await page.locator('form[action$="/register"] button.btn-primary').click();
    await page.waitForURL(/\/account\/status$/);
    await expect(page.locator('.badge', { hasText: 'قيد المراجعة' }).first()).toBeVisible();
    await expect(page.locator('a[href*="/account/documents/"]')).toHaveCount(4);
    // Not approved yet: no catalog.
    await page.goto('/catalog');
    await expect(page).not.toHaveURL(/\/catalog$/);

    // Reviewer: unread notification → application → documents → approve.
    await login(page, users.reviewer, 'ar');
    await expect(page.locator('[data-testid="unread-count"]:visible').first()).toBeVisible();
    await page.locator('main a[href*="/staff/notifications/"]', { hasText: 'صيدلية الاختبار الآلي' }).first().click();
    await expect(page).toHaveURL(/\/staff\/pharmacies\/\d+$/);
    await expect(page.locator('main h1')).toHaveText('صيدلية الاختبار الآلي');
    await expect(page.locator('a[href*="/staff/documents/"]')).toHaveCount(4);
    const doc = await page.request.get(await page.locator('a[href*="/staff/documents/"]').first().getAttribute('href'));
    expect(doc.status()).toBe(200);
    expect(doc.headers()['content-type']).toContain('application/pdf');
    await page.locator('form[action$="/status"]:has(input[value="active"]) button').click();
    await confirmDialog(page);
    await expect(page.locator('.badge', { hasText: 'نشط' }).first()).toBeVisible();

    // Pharmacy: approved, but ordering waits for the verified email.
    await login(page, email, 'ar');
    await page.goto('/catalog');
    await expect(page).toHaveURL(/\/verify-email$/);
    const link = lastVerificationLink();
    expect(link, 'verification email was written by the log mailer').toBeTruthy();
    await page.goto(link);
    await expect(page).toHaveURL(/\/account\/status$/);
    await page.goto('/catalog');
    await expect(page).toHaveURL(/\/catalog$/);
    await expect(page.locator('ul[aria-label] > li.card').first()).toBeVisible();
    expect(problems, problems.join('\n')).toEqual([]);
});

test('a pharmacy asked for corrections can replace only the requested document (English)', async ({ page }) => {
    await login(page, users.changes, 'en');
    await expect(page).toHaveURL(/\/account\/status$/);
    await expect(page.locator('form[action*="/account/documents/"]')).toHaveCount(1);
    await expect(page.locator('form[action$="/account/documents/pharmacy_license"]')).toBeVisible();
    await page.locator('#replace-pharmacy_license').setInputFiles('e2e/fixtures/document.pdf');
    await page.locator('form[action$="/account/documents/pharmacy_license"] button').click();
    await expect(page.locator('[role="status"]').first()).toBeVisible();
    await expect(page.locator('.badge', { hasText: 'Pending review' }).first()).toBeVisible();
    await expect(page.locator('form[action*="/account/documents/"]')).toHaveCount(0);
});
