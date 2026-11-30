import { expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

export const PASSWORD = 'Sendian-Demo-2026';
export const users = {
    buyer: 'nakheel@pharmacy.test', second: 'waha@pharmacy.test', pending: 'amal@pharmacy.test', changes: 'shifa@pharmacy.test', suspended: 'rabie@pharmacy.test',
    admin: 'admin@sendian.test', reviewer: 'reviewer@sendian.test', inventory: 'inventory@sendian.test', orders: 'orders@sendian.test', finance: 'finance@sendian.test',
};

/** Collects console errors and failed requests so every test can assert a clean console. */
export function watchConsole(page) {
    const problems = [];
    page.on('console', (m) => { if (m.type() === 'error') problems.push(`console: ${m.text()}`); });
    page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
    page.on('response', (r) => { if (r.status() >= 500) problems.push(`HTTP ${r.status()} ${r.url()}`); });
    return problems;
}

export async function setLocale(page, locale) {
    await page.goto('/login');
    if ((await page.locator('html').getAttribute('lang')) !== locale) {
        await page.locator(`form[action$="/locale/${locale}"] button`).first().click();
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
    }
    await expect(page.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');
}

export async function login(page, email, locale = 'ar') {
    // Leave the current page first so no in-flight response can re-set the old session cookie.
    await page.goto('about:blank');
    await page.context().clearCookies();
    await setLocale(page, locale);
    await page.locator('#f-email').fill(email);
    await page.locator('#f-password').fill(PASSWORD);
    await page.locator('form[action$="/login"] button.btn-primary').click();
    await page.waitForURL((u) => !u.pathname.startsWith('/login'));
    // The account may have another saved language: make the session match the requested one.
    if ((await page.locator('html').getAttribute('lang')) !== locale) {
        await page.locator(`form[action$="/locale/${locale}"] button`).first().click();
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
    }
}

/** Confirms the styled <dialog> opened by a data-confirm form. */
export async function confirmDialog(page) {
    const dialog = page.locator('#confirm-dialog');
    await expect(dialog).toBeVisible();
    await dialog.locator('[data-confirm-ok]').click();
}

export async function expectNoHorizontalOverflow(page) {
    const report = await page.evaluate(() => {
        const doc = document.documentElement;
        const overflow = doc.scrollWidth - doc.clientWidth;
        if (overflow <= 1) return { overflow, offenders: [] };
        const offenders = [];
        for (const el of document.querySelectorAll('body *')) {
            if (el.closest('.table-wrap, pre, dialog')) continue;
            const r = el.getBoundingClientRect();
            if (r.width > 0 && (r.right > doc.clientWidth + 1 || r.left < -1)) {
                offenders.push(`${el.tagName.toLowerCase()}.${String(el.className).split(' ').slice(0, 3).join('.')} [${Math.round(r.left)}..${Math.round(r.right)}]`);
            }
        }
        return { overflow, offenders: offenders.slice(0, 6) };
    });
    expect(report.overflow, `${new URL(page.url()).pathname} scrolls horizontally by ${report.overflow}px at ${page.viewportSize().width}px: ${report.offenders.join(' | ')}`).toBeLessThanOrEqual(1);
}

/** Latest email-verification link written by the log mailer. */
export function lastVerificationLink() {
    const log = readFileSync('storage/logs/laravel.log', 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=').replace(/&amp;/g, '&');
    const matches = [...log.matchAll(/https?:\/\/[^\s"<>]+\/verify-email\/\d+\/[0-9a-f]+\?[^\s"<>)]+/g)];
    return matches.length ? matches[matches.length - 1][0] : null;
}
