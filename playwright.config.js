import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { MOCK_AI_HOST, MOCK_AI_PORT } from './e2e/mock-ai-server.mjs';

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
            CACHE_STORE: 'array',
            AI_INSIGHTS_ENABLED: 'true',
            AI_INSIGHTS_PROVIDER: 'openai',
            AI_INSIGHTS_MODEL: 'mock-retail-model',
            OPENAI_API_KEY: 'e2e-mock-key',
            OPENAI_URL: `http://${MOCK_AI_HOST}:${MOCK_AI_PORT}/v1`,
        },
    },
});
