import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.PLAYWRIGHT_BASE_URL ?? 'http://127.0.0.1:9999';
const serverEnv = process.env.PLAYWRIGHT_SERVER_ENV;
const serverCommand = serverEnv
    ? `php artisan serve --env=${serverEnv} --host=127.0.0.1 --port=9999`
    : 'php artisan serve --host=127.0.0.1 --port=9999';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: true,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 2 : 0,
    workers: process.env.CI ? 2 : undefined,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL,
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
        reducedMotion: 'reduce',
    },
    webServer: process.env.PLAYWRIGHT_BASE_URL
        ? undefined
        : {
              command: serverCommand,
              url: baseURL,
              reuseExistingServer: !process.env.CI,
              timeout: 120_000,
          },
    projects: [
        { name: 'webkit-iphone-13', use: { ...devices['iPhone 13'] } },
        { name: 'webkit-iphone-se', use: { ...devices['iPhone SE'] } },
        { name: 'chromium-pixel-7', use: { ...devices['Pixel 7'] } },
        { name: 'webkit-ipad', use: { ...devices['iPad Pro 11'] } },
        { name: 'webkit-desktop-safari', use: { ...devices['Desktop Safari'] } },
    ],
});
