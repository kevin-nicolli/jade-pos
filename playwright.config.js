import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const PORT = 8011;
const DB_PATH = path.join(__dirname, 'e2e', 'e2e.sqlite').replace(/\\/g, '/');

export default defineConfig({
    testDir: './e2e',
    testMatch: /.*\.spec\.js/,
    timeout: 120000,
    expect: { timeout: 15000 },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    globalSetup: './e2e/global-setup.mjs',
    use: {
        baseURL: `http://127.0.0.1:${PORT}`,
        trace: 'retain-on-failure',
        acceptDownloads: true,
    },
    projects: [
        {
            name: 'pos-360x740',
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 360, height: 740 },
                isMobile: true,
                hasTouch: true,
            },
        },
        {
            name: 'pos-412x915',
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 412, height: 915 },
                isMobile: true,
                hasTouch: true,
            },
        },
    ],
    webServer: {
        command: `php artisan serve --host=127.0.0.1 --port=${PORT}`,
        url: `http://127.0.0.1:${PORT}/login`,
        reuseExistingServer: false,
        timeout: 120000,
        env: {
            DB_DATABASE: DB_PATH,
            APP_URL: `http://127.0.0.1:${PORT}`,
            APP_ENV: 'local',
        },
    },
});
