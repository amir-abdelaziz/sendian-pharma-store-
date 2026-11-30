import { defineConfig, devices } from '@playwright/test';

const PORT = process.env.E2E_PORT || 8123;

/*
 * Browser tests run against a real server with the demo seed.
 * Chromium is the only engine installed in the build environment; the
 * Firefox / WebKit projects are enabled with E2E_ALL_BROWSERS=1 on a machine
 * where `npx playwright install firefox webkit` has been run.
 */
const engines = [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }];
if (process.env.E2E_ALL_BROWSERS) {
    engines.push({ name: 'firefox', use: { ...devices['Desktop Firefox'] } }, { name: 'webkit', use: { ...devices['Desktop Safari'] } });
}

export default defineConfig({
    testDir: './e2e',
    globalSetup: './e2e/global-setup.js',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 60_000,
    expect: { timeout: 10_000 },
    reporter: [['list']],
    use: {
        baseURL: `http://127.0.0.1:${PORT}`,
        trace: 'off',
        screenshot: 'only-on-failure',
        launchOptions: process.env.PW_CHROMIUM_PATH ? { executablePath: process.env.PW_CHROMIUM_PATH } : {},
    },
    projects: engines,
    webServer: {
        command: `php artisan serve --host=127.0.0.1 --port=${PORT}`,
        url: `http://127.0.0.1:${PORT}/up`,
        reuseExistingServer: !process.env.CI,
        timeout: 60_000,
        env: { PHP_CLI_SERVER_WORKERS: '4', APP_URL: `http://127.0.0.1:${PORT}` },
    },
});
