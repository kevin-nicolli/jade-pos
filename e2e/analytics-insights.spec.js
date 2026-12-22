import { test, expect } from '@playwright/test';
import { MOCK_AI_HOST, MOCK_AI_PORT } from './mock-ai-server.mjs';

const MOCK_CONTROL_URL = `http://${MOCK_AI_HOST}:${MOCK_AI_PORT}`;

async function mockControl(path, body) {
    const response = await fetch(`${MOCK_CONTROL_URL}${path}`, {
        method: body === undefined ? 'GET' : 'POST',
        headers: body === undefined ? undefined : { 'Content-Type': 'application/json' },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    if (!response.ok) {
        throw new Error(`Mock control ${path} failed with ${response.status}.`);
    }
    return response.json();
}

async function login(page, email = 'super.admin@test.com', password = '12345678') {
    await page.goto('/login');
    await page.fill('#email', email);
    await page.fill('#password', password);
    await page.click('#submit');
    await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 30000 });
}

async function regenerate(page, card) {
    const responsePromise = page.waitForResponse((response) => (
        response.url().includes('/analytics/ai-summary') && response.request().method() === 'POST'
    ));
    await card.locator('[data-insights-regenerate]').click();
    const response = await responsePromise;
    expect(response.status()).toBe(200);
    const payload = await response.json();
    await expect(card).toHaveAttribute('aria-busy', 'false');
    return payload;
}

test('Business brief AI path shows AI badges, regenerate failures and fallback notices', async ({ page }) => {
    await mockControl('/__mock/reset', {});
    const pageErrors = [];
    page.on('pageerror', (error) => pageErrors.push(error.message));

    await login(page);
    await page.goto('/dashboard');

    const card = page.locator('[data-insights-root]').first();
    await expect(card).toBeVisible();
    await expect(card).toHaveAttribute('aria-busy', 'false', { timeout: 20000 });

    const sourceBadge = card.locator('[data-insights-source]');
    const sourceLabel = card.locator('[data-insights-source-label]');
    const summary = card.locator('[data-insights-summary]');
    const recommendations = card.locator('[data-insights-recommendations]');
    const notice = card.locator('[data-insights-notice]');

    // Initial load uses the mock AI provider through the real backend.
    await expect(sourceBadge).toHaveText('AI insights');
    await expect(sourceBadge).toHaveClass(/text-emerald-200/);
    await expect(sourceLabel).toHaveText('AI analysis');
    await expect(summary).toHaveText('Mock AI summary 1 for the selected period.');
    await expect(recommendations).toContainText('Restock low stock items first.');
    await expect(recommendations).toContainText('Review peak-hour staffing.');
    await expect(notice).toBeHidden();

    let stats = await mockControl('/__mock/stats');
    expect(stats).toMatchObject({
        requests: 1,
        mode: 'success',
        successCalls: 1,
        lastModel: 'mock-retail-model',
        lastAuthorization: 'Bearer e2e-mock-key',
        lastPromptHasMetrics: true,
    });

    // Provider failure on regenerate falls back to rule-based output and shows a notice.
    await mockControl('/__mock/mode', { mode: 'provider_error' });
    let payload = await regenerate(page, card);
    expect(payload).toMatchObject({
        source: 'rule_based',
        fallback_reason: 'provider_error',
        enabled: true,
    });
    await expect(sourceBadge).toHaveText('Rule-based');
    await expect(sourceBadge).toHaveClass(/text-stone-200/);
    await expect(sourceLabel).toHaveText('Rule-based analysis');
    await expect(notice).toBeVisible();
    await expect(notice).toHaveText('The AI provider is unavailable. Showing rule-based analysis instead.');
    await expect(summary).not.toHaveText('Mock AI summary 1 for the selected period.');
    stats = await mockControl('/__mock/stats');
    expect(stats.requests).toBe(2);

    // Invalid AI output also falls back and shows its own notice.
    await mockControl('/__mock/mode', { mode: 'invalid_output' });
    payload = await regenerate(page, card);
    expect(payload).toMatchObject({
        source: 'rule_based',
        fallback_reason: 'invalid_output',
        enabled: true,
    });
    await expect(sourceBadge).toHaveText('Rule-based');
    await expect(notice).toHaveText('The AI reply failed validation. Showing rule-based analysis instead.');
    stats = await mockControl('/__mock/stats');
    expect(stats.requests).toBe(3);

    // A later successful regenerate restores the AI badge and clears the fallback notice.
    await mockControl('/__mock/mode', { mode: 'success' });
    payload = await regenerate(page, card);
    expect(payload).toMatchObject({
        source: 'ai',
        fallback_reason: null,
        enabled: true,
    });
    await expect(sourceBadge).toHaveText('AI insights');
    await expect(sourceBadge).toHaveClass(/text-emerald-200/);
    await expect(sourceLabel).toHaveText('AI analysis');
    await expect(summary).toHaveText('Mock AI summary 2 for the selected period.');
    await expect(recommendations).toContainText('Review the regenerated margin plan.');
    await expect(recommendations).toContainText('Follow up on open store credit.');
    await expect(notice).toBeHidden();
    await expect(notice).toHaveText('');
    stats = await mockControl('/__mock/stats');
    expect(stats).toMatchObject({ requests: 4, successCalls: 2, mode: 'success' });

    expect(pageErrors).toEqual([]);
});
