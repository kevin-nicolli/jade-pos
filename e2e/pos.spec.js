import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..');
const DB_PATH = path.join(__dirname, 'e2e.sqlite').replace(/\\/g, '/');

async function login(page, email = 'super.admin@test.com', password = '12345678') {
    await page.goto('/login');
    await page.fill('#email', email);
    await page.fill('#password', password);
    await page.click('#submit');
    await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 30000 });
}

async function openPos(page) {
    await page.goto('/app/pos');
    await page.waitForSelector('[data-testid="pos-app"][data-ready="true"]', { timeout: 30000 });
    await page.waitForFunction(
        () => window.__JADE_POS__ && window.__JADE_POS__.state.products.length >= 4,
        null,
        { timeout: 30000 },
    );
}

async function fetchSession(page) {
    return page.evaluate(async () => {
        const res = await fetch('/app/pos/session', {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        return {
            status: res.status,
            cacheControl: res.headers.get('cache-control') || '',
            ...(await res.json()),
        };
    });
}

async function openScanner(page) {
    if ((await page.locator('[data-testid="scanner-panel"]').count()) === 0) {
        await page.click('[data-testid="scanner-toggle"]');
    }
    await expect(page.locator('[data-testid="scanner-panel"]')).toBeVisible();
}

async function scanProduct(page, code) {
    await openScanner(page);
    await page.fill('[data-testid="scanner-manual-input"]', code);
    await page.click('[data-testid="scanner-manual-submit"]');
}

async function completeExactCashSale(page) {
    await page.click('[data-testid="open-checkout"]');
    await expect(page.locator('[data-testid="sheet-checkout"]')).toBeVisible();
    await page.click('[data-testid="quick-bill-exact"]');
    await expect(page.locator('[data-testid="complete-sale"]')).toBeEnabled();
    await page.click('[data-testid="complete-sale"]');
    await expect(page.locator('[data-testid="sheet-receipt"]')).toBeVisible();
}

async function ensureServiceWorker(page) {
    await page.evaluate(async () => {
        await navigator.serviceWorker.ready;
    });
    const hasController = await page.evaluate(() => !!navigator.serviceWorker.controller);
    if (!hasController) {
        await page.reload({ waitUntil: 'domcontentloaded' });
        await page.waitForSelector('[data-testid="pos-app"][data-ready="true"]', { timeout: 30000 });
    }
    await page.waitForFunction(() => !!navigator.serviceWorker.controller, null, { timeout: 20000 });
}

function queryDb() {
    const out = execFileSync('php', [path.join(__dirname, 'query-db.php')], {
        cwd: ROOT,
        env: { ...process.env, DB_DATABASE: DB_PATH },
    }).toString();
    return JSON.parse(out);
}

test('layout: no horizontal overflow, 48px targets, sheets open and close', async ({ page }) => {
    await login(page);
    await openPos(page);

    const overflow = await page.evaluate(() => ({
        doc: document.documentElement.scrollWidth,
        body: document.body.scrollWidth,
        win: window.innerWidth,
    }));
    expect(overflow.doc).toBeLessThanOrEqual(overflow.win);
    expect(overflow.body).toBeLessThanOrEqual(overflow.win);

    const smallTargets = await page.evaluate(() => {
        const els = Array.from(document.querySelectorAll('button, input:not([type="hidden"]), [role="button"]'));
        return els
            .filter((el) => {
                const r = el.getBoundingClientRect();
                const s = getComputedStyle(el);
                return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.display !== 'none';
            })
            .map((el) => {
                const r = el.getBoundingClientRect();
                return {
                    testid: el.dataset.testid || el.getAttribute('aria-label') || (el.textContent || '').trim().slice(0, 24),
                    w: Math.round(r.width),
                    h: Math.round(r.height),
                };
            })
            .filter((x) => x.w < 48 || x.h < 48);
    });
    expect(smallTargets).toEqual([]);

    // Search sheet opens and closes with the close button.
    await page.click('[data-testid="open-search"]');
    await expect(page.locator('[data-testid="sheet-search"]')).toBeVisible();
    await page.click('[data-testid="sheet-search"] [data-testid="sheet-close"]');
    await expect(page.locator('[data-testid="sheet-search"]')).toHaveCount(0);

    // Item sheet opens from a product result and closes with the overlay.
    await page.click('[data-testid="open-search"]');
    await page.click('[data-testid="product-option-DEMO-001"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toBeVisible();
    await page.locator('[data-testid="sheet-overlay-item"]').click({ position: { x: 16, y: 16 } });
    await expect(page.locator('[data-testid="sheet-item"]')).toHaveCount(0);

    // Scanner strip opens and closes.
    await page.click('[data-testid="scanner-toggle"]');
    await expect(page.locator('[data-testid="scanner-panel"]')).toBeVisible();
    await page.click('[data-testid="scanner-close"]');
    await expect(page.locator('[data-testid="scanner-panel"]')).toHaveCount(0);

    // Backup sheet shows storage info and closes.
    await page.click('[data-testid="open-backup"]');
    await expect(page.locator('[data-testid="sheet-backup"]')).toBeVisible();
    await expect(page.locator('[data-testid="storage-info"]')).toContainText('MB');
    await page.click('[data-testid="sheet-backup"] [data-testid="sheet-close"]');
    await expect(page.locator('[data-testid="sheet-backup"]')).toHaveCount(0);

    // Queue sheet opens and closes.
    await page.click('[data-testid="open-queue"]');
    await expect(page.locator('[data-testid="sheet-queue"]')).toBeVisible();
    await page.click('[data-testid="sheet-queue"] [data-testid="sheet-close"]');
    await expect(page.locator('[data-testid="sheet-queue"]')).toHaveCount(0);
});

test('pos shell is safe to precache: no sync token in cached HTML or storage', async ({ page, browser }) => {
    await login(page);
    await openPos(page);
    await ensureServiceWorker(page);

    const session = await fetchSession(page);
    expect(session.status).toBe(200);
    expect(session.cacheControl).toContain('no-store');
    expect(session.syncToken).toBeTruthy();

    const cachedShell = await page.evaluate(async () => {
        for (const name of await caches.keys()) {
            const cache = await caches.open(name);
            for (const req of await cache.keys()) {
                if (new URL(req.url).pathname === '/app/pos') {
                    return await (await cache.match(req)).text();
                }
            }
        }
        return null;
    });
    expect(cachedShell).not.toBeNull();
    expect(cachedShell).not.toContain(session.syncToken);
    expect(cachedShell).not.toContain('"syncToken"');

    const stored = await page.evaluate(() => localStorage.getItem('jade_pos_sync_token'));
    expect(stored).toBeNull();

    // Logout: the session endpoint rejects access and no token is stored in the browser.
    await page.goto('/home');
    await page.evaluate(() => document.getElementById('logout-form').submit());
    await page.waitForURL((url) => url.pathname === '/' || url.pathname.startsWith('/login'), { timeout: 30000 });
    const afterLogout = await page.evaluate(async () => {
        const res = await fetch('/app/pos/session', {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        return { status: res.status, stored: localStorage.getItem('jade_pos_sync_token') };
    });
    expect(afterLogout.status).toBe(401);
    expect(afterLogout.stored).toBeNull();

    const anon = await browser.newContext();
    const anonPage = await anon.newPage();
    const denied = await anonPage.request.get('/app/pos/session', { headers: { Accept: 'application/json' } });
    expect(denied.status()).toBe(401);
    await anon.close();
});

test('service worker update while logged out caches POS shell, not login page', async ({ page }) => {
    await login(page);
    await openPos(page);
    await ensureServiceWorker(page);

    await page.goto('/home');
    await page.evaluate(() => document.getElementById('logout-form').submit());
    await page.waitForURL((url) => url.pathname === '/' || url.pathname.startsWith('/login'), { timeout: 30000 });

    // Start the update from a clean cache while logged out.
    await page.evaluate(async () => {
        for (const name of await caches.keys()) {
            await caches.delete(name);
        }
    });

    const swPath = path.join(ROOT, 'public', 'build', 'sw.js');
    const originalSw = fs.readFileSync(swPath);
    let updated = false;
    try {
        fs.appendFileSync(swPath, `\n// e2e update ${Date.now()}\n`);

        updated = await page.evaluate(async () => {
            const registration = (await navigator.serviceWorker.getRegistrations())[0];
            if (!registration) return false;

            const changed = new Promise((resolve) => {
                const timer = setTimeout(() => resolve(false), 15000);
                navigator.serviceWorker.addEventListener('controllerchange', () => {
                    clearTimeout(timer);
                    resolve(true);
                }, { once: true });
            });

            await registration.update();
            return changed;
        });
    } finally {
        fs.writeFileSync(swPath, originalSw);
    }
    expect(fs.readFileSync(swPath).equals(originalSw)).toBe(true);
    expect(updated).toBe(true);

    const cachedShells = await page.evaluate(async () => {
        const matches = [];
        for (const name of await caches.keys()) {
            const cache = await caches.open(name);
            for (const req of await cache.keys()) {
                if (new URL(req.url).pathname === '/app/pos') {
                    matches.push(await (await cache.match(req)).text());
                }
            }
        }
        return matches;
    });

    expect(cachedShells.length).toBeGreaterThan(0);
    for (const html of cachedShells) {
        expect(html).toContain('id="pos-app"');
        expect(html).not.toContain('id="login"');
    }
});

test('offline reload: catalog stays available with zero errors', async ({ page, context }) => {
    await login(page);
    await openPos(page);
    await ensureServiceWorker(page);

    const errors = [];
    page.on('pageerror', (err) => errors.push(`pageerror: ${err.message}`));
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(`console: ${msg.text()}`);
    });

    await context.setOffline(true);
    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.waitForSelector('[data-testid="pos-app"][data-ready="true"]', { timeout: 30000 });

    const info = await page.evaluate(() => ({
        products: window.__JADE_POS__.state.products.length,
        online: navigator.onLine,
        badge: document.querySelector('[data-testid="sync-badge"]').textContent.trim(),
    }));

    expect(info.products).toBeGreaterThanOrEqual(4);
    expect(info.online).toBe(false);
    expect(info.badge).toContain('Offline • 0 queued');
    expect(errors).toEqual([]);
});

test('offline multi-unit checkouts sync on reconnect without duplicates', async ({ page, context }) => {
    await login(page);
    await openPos(page);
    await ensureServiceWorker(page);

    const initial = await page.evaluate(async () => {
        const products = await window.__JADE_POS__.getProducts();
        return {
            cola: products.find((p) => p.code === 'DEMO-001').quantity,
            rice: products.find((p) => p.code === 'DEMO-RICE').quantity,
        };
    });

    await context.setOffline(true);
    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.waitForSelector('[data-testid="pos-app"][data-ready="true"]', { timeout: 30000 });
    await expect(page.locator('[data-testid="sync-badge"]')).toContainText('Offline • 0 queued');

    // Checkout 1: Coca-Cola, 2 packs, exact cash.
    await page.click('[data-testid="scanner-toggle"]');
    await page.fill('[data-testid="scanner-manual-input"]', 'DEMO-001');
    await page.click('[data-testid="scanner-manual-submit"]');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await expect(page.locator('[data-testid="scanner-toast"]')).toContainText('Coca-Cola');

    await page.click('[data-testid="line-edit"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toBeVisible();
    await page.click('[data-testid="unit-pill-pack"]');
    await page.click('[data-testid="keypad-item-backspace"]');
    await page.click('[data-testid="keypad-item-2"]');
    await expect(page.locator('[data-testid="item-qty-display"]')).toHaveText('2');
    await page.click('[data-testid="item-update"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toHaveCount(0);
    await expect(page.locator('[data-testid="line-unit-select"] option:checked')).toHaveText('pack');
    await expect(page.locator('[data-testid="line-total"]')).toHaveText('₱1,680.00');

    await page.click('[data-testid="open-checkout"]');
    await expect(page.locator('[data-testid="sheet-checkout"]')).toBeVisible();
    await page.click('[data-testid="quick-bill-exact"]');
    await page.click('[data-testid="complete-sale"]');
    await expect(page.locator('[data-testid="sheet-receipt"]')).toBeVisible();
    await expect(page.locator('[data-testid="receipt-number"]')).toContainText('OFFLINE-');
    await expect(page.locator('[data-testid="receipt-sync-pill"]')).toContainText('Queued');
    await page.click('[data-testid="receipt-new-sale"]');
    await expect(page.locator('[data-testid="sheet-receipt"]')).toHaveCount(0);

    // Checkout 2: Jade Rice, 1.5 kg via keypad, ₱500 bill.
    await page.click('[data-testid="open-search"]');
    await page.fill('[data-testid="search-input"]', 'Jade Rice');
    await page.click('[data-testid="product-option-DEMO-RICE"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toBeVisible();
    await page.click('[data-testid="keypad-item-backspace"]');
    await page.click('[data-testid="keypad-item-1"]');
    await page.click('[data-testid="keypad-item-."]');
    await page.click('[data-testid="keypad-item-5"]');
    await expect(page.locator('[data-testid="item-qty-display"]')).toHaveText('1.5');
    await expect(page.locator('[data-testid="item-subtotal"]')).toHaveText('₱82.50');
    await page.click('[data-testid="item-update"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toHaveCount(0);

    await page.click('[data-testid="open-checkout"]');
    await page.click('[data-testid="quick-bill-500"]');
    await expect(page.locator('[data-testid="tendered-readout"]')).toHaveText('₱500.00');
    await expect(page.locator('[data-testid="change-due"]')).toHaveText('₱417.50');
    await page.click('[data-testid="complete-sale"]');
    await expect(page.locator('[data-testid="sheet-receipt"]')).toBeVisible();
    await expect(page.locator('[data-testid="receipt-change"]')).toHaveText('₱417.50');
    await page.click('[data-testid="receipt-new-sale"]');

    const offlineState = await page.evaluate(async () => {
        const sales = await window.__JADE_POS__.getSales();
        const queue = await window.__JADE_POS__.getQueue();
        const products = await window.__JADE_POS__.getProducts();
        return {
            sales,
            queue,
            colaQty: products.find((p) => p.code === 'DEMO-001').quantity,
            riceQty: products.find((p) => p.code === 'DEMO-RICE').quantity,
        };
    });

    expect(offlineState.sales).toHaveLength(2);
    expect(offlineState.queue).toHaveLength(2);
    expect(offlineState.queue.every((q) => /^[0-9a-f-]{36}$/.test(q.client_uuid))).toBe(true);
    expect(offlineState.colaQty).toBeCloseTo(initial.cola - 24, 3);
    expect(offlineState.riceQty).toBeCloseTo(initial.rice - 1.5, 3);
    await expect(page.locator('[data-testid="sync-badge"]')).toContainText('Offline • 2 queued');

    const payloads = offlineState.queue.map((q) => q.payload);

    // Reconnect: auto-sync pushes the queue and pulls authoritative stock.
    await context.setOffline(false);
    await page.waitForFunction(() => {
        const badge = document.querySelector('[data-testid="sync-badge"]');
        return badge && badge.dataset.status === 'synced';
    }, null, { timeout: 30000 });

    const after = await page.evaluate(async () => {
        const sales = await window.__JADE_POS__.getSales();
        const queue = await window.__JADE_POS__.getQueue();
        const products = await window.__JADE_POS__.getProducts();
        return {
            sales,
            queue,
            colaQty: products.find((p) => p.code === 'DEMO-001').quantity,
            riceQty: products.find((p) => p.code === 'DEMO-RICE').quantity,
        };
    });

    expect(after.queue).toHaveLength(0);
    expect(after.sales).toHaveLength(2);
    expect(after.sales.every((s) => s.sync_status === 'synced' && s.server_id)).toBe(true);
    expect(after.colaQty).toBeCloseTo(initial.cola - 24, 3);
    expect(after.riceQty).toBeCloseTo(initial.rice - 1.5, 3);

    const ourUuids = after.sales.map((s) => s.client_uuid).sort();
    const dbCheck = queryDb();
    const matching = dbCheck.sales.filter((s) => ourUuids.includes(s.client_uuid));
    expect(matching).toHaveLength(2);
    expect(new Set(matching.map((s) => s.client_uuid)).size).toBe(2);

    // Re-posting the same payload is idempotent and creates no duplicate.
    const token = (await fetchSession(page)).syncToken;
    const duplicate = await page.evaluate(async ({ token, payload }) => {
        const res = await fetch('/api/v1/sync/sales', {
            method: 'POST',
            headers: {
                Authorization: `Bearer ${token}`,
                Accept: 'application/vnd.api+json',
                'Content-Type': 'application/vnd.api+json',
            },
            body: JSON.stringify(payload),
        });
        const json = await res.json();
        return { status: res.status, duplicate: json.meta?.duplicate, id: json.data?.id };
    }, { token, payload: payloads[0] });

    expect(duplicate.status).toBe(200);
    expect(duplicate.duplicate).toBe(true);

    const dbCheckAfter = queryDb();
    const matchingAfter = dbCheckAfter.sales.filter((s) => ourUuids.includes(s.client_uuid));
    expect(matchingAfter).toHaveLength(2);
});

test('backup export and restore into a fresh context', async ({ page, context, browser }) => {
    await login(page);
    await openPos(page);
    await ensureServiceWorker(page);
    const token = (await fetchSession(page)).syncToken;
    expect(token).toBeTruthy();

    await context.setOffline(true);
    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.waitForSelector('[data-testid="pos-app"][data-ready="true"]', { timeout: 30000 });

    // One offline sale: Instant Noodles x2, exact cash.
    await page.click('[data-testid="scanner-toggle"]');
    await page.fill('[data-testid="scanner-manual-input"]', 'DEMO-004');
    await page.click('[data-testid="scanner-manual-submit"]');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await page.click('[data-testid="line-inc"]');
    await expect(page.locator('[data-testid="line-qty"]')).toHaveText('2');
    await page.click('[data-testid="open-checkout"]');
    await page.click('[data-testid="quick-bill-exact"]');
    await page.click('[data-testid="complete-sale"]');
    await expect(page.locator('[data-testid="sheet-receipt"]')).toBeVisible();
    await page.click('[data-testid="receipt-new-sale"]');

    // Export full backup.
    await page.click('[data-testid="open-backup"]');
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.click('[data-testid="backup-export"]'),
    ]);
    const backupPath = path.join(os.tmpdir(), `jade-pos-e2e-${Date.now()}.json`);
    await download.saveAs(backupPath);
    const backupData = JSON.parse(fs.readFileSync(backupPath, 'utf8'));

    expect(backupData.schema_version).toBe(1);
    expect(backupData.checksum).toMatch(/^[0-9a-f]{64}$/);
    expect(backupData.tables.sales).toHaveLength(1);
    expect(backupData.tables.sync_queue).toHaveLength(1);
    expect(backupData.tables.products.length).toBeGreaterThanOrEqual(4);

    expect(JSON.stringify(backupData)).not.toContain(token);

    const validation = await page.evaluate((data) => window.__JADE_POS__.backup.validateBackup(data), backupData);
    expect(validation.ok).toBe(true);

    // Fresh context with the same login session.
    const storageState = await context.storageState();
    const freshContext = await browser.newContext({
        storageState,
        viewport: page.viewportSize(),
        isMobile: true,
        hasTouch: true,
        acceptDownloads: true,
    });
    const freshPage = await freshContext.newPage();
    await freshPage.goto('/app/pos');
    await freshPage.waitForSelector('[data-testid="pos-app"][data-ready="true"]', { timeout: 30000 });
    await freshPage.waitForFunction(
        () => window.__JADE_POS__ && window.__JADE_POS__.state.products.length >= 4,
        null,
        { timeout: 30000 },
    );

    // Wipe IndexedDB, reload, then go offline before importing.
    await freshPage.evaluate(async () => {
        window.__JADE_POS__.db.close();
        await new Promise((resolve) => {
            const req = indexedDB.deleteDatabase('jade_pos_db');
            req.onsuccess = () => resolve();
            req.onerror = () => resolve();
            req.onblocked = () => resolve();
        });
    });
    await freshPage.reload({ waitUntil: 'domcontentloaded' });
    await freshPage.waitForSelector('[data-testid="pos-app"][data-ready="true"]', { timeout: 30000 });
    await freshContext.setOffline(true);

    await freshPage.click('[data-testid="open-backup"]');
    await freshPage.setInputFiles('[data-testid="backup-import-input"]', backupPath);
    await expect(freshPage.locator('[data-testid="backup-preview"]')).toBeVisible();
    await expect(freshPage.locator('[data-testid="preview-sales"]')).toHaveText('1');
    await expect(freshPage.locator('[data-testid="preview-queue"]')).toHaveText('1');
    await expect(freshPage.locator('[data-testid="preview-products"]')).toHaveText(String(backupData.tables.products.length));

    const [safety] = await Promise.all([
        freshPage.waitForEvent('download'),
        freshPage.click('[data-testid="backup-replace"]'),
    ]);
    expect(safety.suggestedFilename()).toContain('jade-pos-safety');

    await freshPage.waitForFunction(() => window.__JADE_POS__.state.sales.length === 1, null, { timeout: 15000 });

    const restored = await freshPage.evaluate(async () => ({
        products: (await window.__JADE_POS__.getProducts()).length,
        units: (await window.__JADE_POS__.db.units.toArray()).length,
        settings: (await window.__JADE_POS__.db.settings.toArray()).length,
        sales: await window.__JADE_POS__.getSales(),
        queue: await window.__JADE_POS__.getQueue(),
    }));

    expect(restored.products).toBe(backupData.tables.products.length);
    expect(restored.units).toBe(backupData.tables.units.length);
    expect(restored.settings).toBe(backupData.tables.settings.length);
    expect(restored.sales).toHaveLength(1);
    expect(restored.sales[0].client_uuid).toBe(backupData.tables.sales[0].client_uuid);
    expect(restored.sales[0].receipt_number).toBe(backupData.tables.sales[0].receipt_number);
    expect(restored.sales[0].total).toBe(backupData.tables.sales[0].total);
    expect(restored.queue).toHaveLength(1);
    expect(restored.queue[0].client_uuid).toBe(backupData.tables.sync_queue[0].client_uuid);

    await freshContext.close();
    fs.rmSync(backupPath, { force: true });
});

test('checkout blocks overselling and shows available stock', async ({ page }) => {
    await login(page);
    await openPos(page);

    // Add Coffee Beans 30 kg, then 25 kg: total 55 kg against 50 kg on hand.
    await page.click('[data-testid="open-search"]');
    await page.fill('[data-testid="search-input"]', 'Coffee Beans');
    await page.click('[data-testid="product-option-DEMO-COFFEE"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toBeVisible();
    await page.click('[data-testid="keypad-item-backspace"]');
    await page.click('[data-testid="keypad-item-3"]');
    await page.click('[data-testid="keypad-item-0"]');
    await expect(page.locator('[data-testid="item-qty-display"]')).toHaveText('30');
    await page.click('[data-testid="item-update"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toHaveCount(0);

    await page.click('[data-testid="open-search"]');
    await page.fill('[data-testid="search-input"]', 'Coffee Beans');
    await page.click('[data-testid="product-option-DEMO-COFFEE"]');
    await page.click('[data-testid="keypad-item-backspace"]');
    await page.click('[data-testid="keypad-item-2"]');
    await page.click('[data-testid="keypad-item-5"]');
    await expect(page.locator('[data-testid="item-qty-display"]')).toHaveText('25');
    await page.click('[data-testid="item-update"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toHaveCount(0);
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(2);

    await page.click('[data-testid="open-checkout"]');
    await page.click('[data-testid="quick-bill-exact"]');
    await expect(page.locator('[data-testid="stock-warning"]')).toBeVisible();
    await expect(page.locator('[data-testid="stock-warning"]')).toContainText('Coffee Beans');
    await expect(page.locator('[data-testid="stock-warning"]')).toContainText('need 55 kg');
    await expect(page.locator('[data-testid="stock-warning"]')).toContainText('only 50 kg left');
    await expect(page.locator('[data-testid="complete-sale"]')).toBeDisabled();

    // Lower the second line to 20 kg: total 50 kg, so checkout is allowed.
    await page.click('[data-testid="sheet-checkout"] [data-testid="sheet-close"]');
    await page.locator('[data-testid="line-edit"]').nth(1).click();
    await expect(page.locator('[data-testid="sheet-item"]')).toBeVisible();
    await page.click('[data-testid="keypad-item-backspace"]');
    await page.click('[data-testid="keypad-item-backspace"]');
    await page.click('[data-testid="keypad-item-2"]');
    await page.click('[data-testid="keypad-item-0"]');
    await expect(page.locator('[data-testid="item-qty-display"]')).toHaveText('20');
    await page.click('[data-testid="item-update"]');
    await expect(page.locator('[data-testid="sheet-item"]')).toHaveCount(0);

    await page.click('[data-testid="open-checkout"]');
    await page.click('[data-testid="quick-bill-exact"]');
    await expect(page.locator('[data-testid="stock-warning"]')).toHaveCount(0);
    await expect(page.locator('[data-testid="complete-sale"]')).toBeEnabled();
});

test('B2B toggle applies wholesale pricing to cart, checkout total, payload and server sale', async ({ page }) => {
    await login(page);
    await openPos(page);

    await page.click('[data-testid="mode-B2B"]');
    await expect(page.locator('[data-testid="mode-B2B"]')).toHaveClass(/pos-pill-active/);

    await page.click('[data-testid="open-search"]');
    await page.fill('[data-testid="search-input"]', 'Instant Noodles');
    await expect(page.locator('[data-testid="product-option-DEMO-004"]')).toContainText('₱12.00');
    await page.click('[data-testid="product-option-DEMO-004"]');
    await expect(page.locator('[data-testid="sheet-search"]')).toBeVisible();
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await page.click('[data-testid="sheet-search"] [data-testid="sheet-close"]');
    await expect(page.locator('[data-testid="sheet-search"]')).toHaveCount(0);
    await expect(page.locator('[data-testid="line-total"]')).toHaveText('₱12.00');
    await expect(page.locator('[data-testid="open-checkout"]')).toContainText('₱12.00');

    await page.click('[data-testid="open-checkout"]');
    await expect(page.locator('[data-testid="checkout-total"]')).toHaveText('₱12.00');
    await page.click('[data-testid="quick-bill-exact"]');
    await expect(page.locator('[data-testid="tendered-readout"]')).toHaveText('₱12.00');

    const requestPromise = page.waitForRequest((req) => req.url().includes('/api/v1/sync/sales') && req.method() === 'POST');
    await page.click('[data-testid="complete-sale"]');
    const request = await requestPromise;
    expect(request.postDataJSON().pricing_mode).toBe('b2b');
    expect(request.postDataJSON().paid_amount).toBe(12);
    await expect(page.locator('[data-testid="sheet-receipt"]')).toBeVisible();
    await expect(page.locator('[data-testid="receipt-total"]')).toHaveText('₱12.00');

    await page.waitForFunction(async () => {
        const sales = await window.__JADE_POS__.getSales();
        return sales.length === 1 && sales[0].sync_status === 'synced';
    }, null, { timeout: 30000 });
    const syncedTotal = await page.evaluate(async () => (await window.__JADE_POS__.getSales())[0].total);
    expect(syncedTotal).toBe(12);
});

test('Senior and PWD discount templates apply BIR discount and sync beneficiary details', async ({ page }) => {
    await login(page);
    await openPos(page);

    await scanProduct(page, 'DEMO-004');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await page.click('[data-testid="open-checkout"]');
    await expect(page.locator('[data-testid="checkout-total"]')).toHaveText('₱15.00');

    await page.click('[data-testid="discount-template-senior"]');
    await expect(page.locator('[data-testid="statutory-discount-panel"]')).toBeVisible();
    await expect(page.locator('[data-testid="statutory-discount-note"]')).toContainText('Senior');
    await expect(page.locator('[data-testid="checkout-total"]')).toHaveText('₱10.71');
    await expect(page.locator('[data-testid="checkout-discount"]')).toHaveText('-₱4.29');

    await page.click('[data-testid="discount-template-pwd"]');
    await expect(page.locator('[data-testid="statutory-discount-note"]')).toContainText('PWD');
    await expect(page.locator('[data-testid="checkout-total"]')).toHaveText('₱10.71');
    await page.click('[data-testid="discount-template-senior"]');
    await expect(page.locator('[data-testid="statutory-discount-note"]')).toContainText('Senior');

    await page.click('[data-testid="quick-bill-exact"]');
    await page.click('[data-testid="complete-sale"]');
    await expect(page.locator('[data-testid="beneficiary-error"]')).toBeVisible();
    await page.fill('[data-testid="beneficiary-name"]', 'Maria Santos');
    await page.fill('[data-testid="beneficiary-id"]', 'SC-123456');
    await expect(page.locator('[data-testid="beneficiary-error"]')).toHaveCount(0);

    const requestPromise = page.waitForRequest((req) => req.url().includes('/api/v1/sync/sales') && req.method() === 'POST');
    await page.click('[data-testid="complete-sale"]');
    const request = await requestPromise;
    const payload = request.postDataJSON();
    expect(payload.discount_type).toBe('sc');
    expect(payload.beneficiary_name).toBe('Maria Santos');
    expect(payload.beneficiary_id_no).toBe('SC-123456');
    expect(payload.discount_percentage).toBe(0);
    expect(payload.tax_percentage).toBe(0);
    expect(payload.paid_amount).toBe(10.71);

    await expect(page.locator('[data-testid="sheet-receipt"]')).toBeVisible();
    await expect(page.locator('[data-testid="receipt-total"]')).toHaveText('₱10.71');
    await expect(page.locator('[data-testid="receipt-discount"]')).toHaveText('-₱4.29');
    await expect(page.locator('[data-testid="receipt-beneficiary-name"]')).toHaveText('Maria Santos');
    await expect(page.locator('[data-testid="receipt-beneficiary-id"]')).toHaveText('SC-123456');

    await page.waitForFunction(async () => {
        const sales = await window.__JADE_POS__.getSales();
        return sales.length === 1 && sales[0].sync_status === 'synced';
    }, null, { timeout: 30000 });
    const synced = await page.evaluate(async () => (await window.__JADE_POS__.getSales())[0]);
    expect(synced.discount_type).toBe('sc');
    expect(synced.total).toBe(10.71);
    expect(synced.vat_exempt_sales).toBe(13.39);
});

test('Needs Review queue entries can be retried or dismissed and update the badge', async ({ page }) => {
    await login(page);
    await openPos(page);

    const seeded = await page.evaluate(async () => {
        const product = (await window.__JADE_POS__.db.products.toArray()).find((p) => p.code === 'DEMO-004');
        const stockBefore = Number(product.quantity);
        const now = new Date().toISOString();
        const ids = ['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'];
        await window.__JADE_POS__.db.products.update(String(product.id), { quantity: stockBefore - ids.length });
        for (const [index, uuid] of ids.entries()) {
            await window.__JADE_POS__.db.sales.put({
                client_uuid: uuid,
                receipt_number: `OFFLINE-TEST-${index + 1}`,
                date: now.slice(0, 10),
                created_at: now,
                mode: 'B2C',
                items: [{
                    product_id: product.id,
                    name: product.name,
                    unit_id: null,
                    unit_short_name: 'pc',
                    conversion_factor: 1,
                    base_quantity: 1,
                    quantity: 1,
                    price: 15,
                    sub_total: 15,
                    discount: 0,
                    discount_type: 'fixed',
                }],
                subtotal: 15,
                discount_percentage: 0,
                discount_amount: 0,
                tax_percentage: 0,
                tax_amount: 0,
                total: 15,
                paid: 15,
                change: 0,
                payment_method: 'Cash',
                sync_status: 'queued',
                server_id: null,
                server_reference: null,
                synced_at: null,
                error: null,
            });
            await window.__JADE_POS__.db.sync_queue.put({
                client_uuid: uuid,
                type: 'sale',
                payload: {
                    client_uuid: uuid,
                    date: now.slice(0, 10),
                    tax_percentage: 0,
                    discount_percentage: 0,
                    shipping_amount: 0,
                    paid_amount: 15,
                    payment_method: 'Cash',
                    pricing_mode: 'b2c',
                    note: null,
                    items: [{
                        product_id: Number(product.id),
                        unit_id: null,
                        unit_short_name: 'pc',
                        quantity: 999999,
                        discount: 0,
                        discount_type: 'fixed',
                    }],
                },
                status: 'pending',
                attempts: 0,
                next_attempt_at: 0,
                last_error: null,
                created_at: now,
                updated_at: now,
            });
        }
        await window.__JADE_POS__.reloadLocal();
        await window.__JADE_POS__.sync.runSync();
        await window.__JADE_POS__.reloadLocal();
        const afterReject = await window.__JADE_POS__.db.products.get(String(product.id));
        return { ids, stockBefore, stockAfterReject: Number(afterReject.quantity) };
    });
    const uuids = seeded.ids;
    expect(seeded.stockAfterReject).toBeCloseTo(seeded.stockBefore, 3);

    await expect(page.locator('[data-testid="sync-badge"]')).toHaveAttribute('data-status', 'issue');
    await expect(page.locator('[data-testid="sync-badge"]')).toContainText('Sync error');

    await page.click('[data-testid="open-queue"]');
    await expect(page.locator('[data-testid="sheet-queue"]')).toBeVisible();
    await expect(page.locator('[data-testid="queue-item"]')).toHaveCount(2);
    await expect(page.locator('[data-testid="queue-status"]').first()).toHaveText('Needs Review');
    await expect(page.locator('[data-testid="queue-retry"]')).toHaveCount(2);
    await expect(page.locator('[data-testid="queue-dismiss"]')).toHaveCount(2);

    // Retry the first entry. A successful response marks it synced and leaves the second for dismissal.
    await page.route('**/api/v1/sync/sales', async (route) => {
        if (route.request().method() !== 'POST') {
            await route.continue();
            return;
        }
        await route.fulfill({
            status: 201,
            contentType: 'application/vnd.api+json',
            body: JSON.stringify({
                data: { id: '9001', type: 'sales', attributes: { reference: 'SYNC' } },
                meta: { duplicate: false, server_time: new Date().toISOString() },
            }),
        });
    });
    await page.locator('[data-testid="queue-item"]').first().locator('[data-testid="queue-retry"]').click();
    await expect(page.locator('[data-testid="queue-item"]')).toHaveCount(1);
    await expect(page.locator('[data-testid="sync-badge"]')).toContainText('Sync error');
    const retried = await page.evaluate(async (uuid) => {
        const sale = await window.__JADE_POS__.db.sales.get(uuid);
        const queue = await window.__JADE_POS__.db.sync_queue.get(uuid);
        return { status: sale?.sync_status, queued: Boolean(queue) };
    }, uuids[0]);
    expect(retried).toEqual({ status: 'synced', queued: false });
    const stockAfterRetry = await page.evaluate(async () => {
        const product = (await window.__JADE_POS__.db.products.toArray()).find((p) => p.code === 'DEMO-004');
        return Number(product.quantity);
    });
    expect(stockAfterRetry).toBeCloseTo(seeded.stockBefore - 1, 3);

    // Dismiss the remaining dead-lettered entry. The badge clears and the queue is empty.
    await page.locator('[data-testid="queue-dismiss"]').click();
    await expect(page.locator('[data-testid="queue-empty"]')).toBeVisible();
    await expect(page.locator('[data-testid="queue-item"]')).toHaveCount(0);
    await expect(page.locator('[data-testid="sync-badge"]')).toHaveAttribute('data-status', 'synced');
    await expect(page.locator('[data-testid="sync-badge"]')).toContainText('Online');
    const dismissed = await page.evaluate(async (uuid) => {
        const sale = await window.__JADE_POS__.db.sales.get(uuid);
        const queue = await window.__JADE_POS__.db.sync_queue.get(uuid);
        return { status: sale?.sync_status, queued: Boolean(queue) };
    }, uuids[1]);
    expect(dismissed).toEqual({ status: 'dismissed', queued: false });
    const stockAfterDismiss = await page.evaluate(async () => {
        const product = (await window.__JADE_POS__.db.products.toArray()).find((p) => p.code === 'DEMO-004');
        return Number(product.quantity);
    });
    expect(stockAfterDismiss).toBeCloseTo(seeded.stockBefore - 1, 3);
});

test('Sync Now retry keeps a needs-review sale and released stock on a temporary error', async ({ page }) => {
    await login(page);
    await openPos(page);

    let mode = 'reject';
    await page.route('**/api/v1/sync/sales', async (route) => {
        if (route.request().method() !== 'POST' || mode === 'pass') {
            await route.continue();
            return;
        }
        if (mode === 'reject') {
            await route.fulfill({
                status: 422,
                contentType: 'application/vnd.api+json',
                body: JSON.stringify({ errors: [{ detail: 'Server rejected sale' }] }),
            });
            return;
        }
        await route.fulfill({
            status: 500,
            contentType: 'application/json',
            body: JSON.stringify({ message: 'Temporary server error' }),
        });
    });

    const stockBefore = await page.evaluate(async () => {
        const product = (await window.__JADE_POS__.db.products.toArray()).find((p) => p.code === 'DEMO-004');
        return Number(product.quantity);
    });

    await scanProduct(page, 'DEMO-004');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await completeExactCashSale(page);
    await page.waitForFunction(async () => {
        const sales = await window.__JADE_POS__.getSales();
        const queue = await window.__JADE_POS__.getQueue();
        return sales.some((s) => s.sync_status === 'needs_review') && queue.some((e) => e.status === 'needs_review');
    }, null, { timeout: 15000 });
    await expect(page.locator('[data-testid="sync-badge"]')).toHaveAttribute('data-status', 'issue');

    const afterReject = await page.evaluate(async () => {
        const sales = (await window.__JADE_POS__.getSales()).filter((s) => s.sync_status === 'needs_review');
        const queue = await window.__JADE_POS__.getQueue();
        const product = (await window.__JADE_POS__.db.products.toArray()).find((p) => p.code === 'DEMO-004');
        return {
            saleCount: sales.length,
            stockReleased: sales[0]?.stock_released,
            queueStatus: queue[0]?.status,
            stock: Number(product.quantity),
        };
    });
    expect(afterReject).toEqual({
        saleCount: 1,
        stockReleased: true,
        queueStatus: 'needs_review',
        stock: stockBefore,
    });

    await page.click('[data-testid="receipt-new-sale"]');
    await page.click('[data-testid="open-queue"]');
    await expect(page.locator('[data-testid="sheet-queue"]')).toBeVisible();

    // Sync Now retries the needs-review sale, but the server returns a temporary error.
    mode = 'temp';
    await page.click('[data-testid="queue-sync-now"]');
    await page.waitForFunction(async () => {
        const queue = await window.__JADE_POS__.getQueue();
        return queue.length === 1 && queue[0].status === 'needs_review' && /500/.test(queue[0].last_error || '');
    }, null, { timeout: 15000 });
    await expect(page.locator('[data-testid="sync-badge"]')).toHaveAttribute('data-status', 'issue');

    const afterTemporaryError = await page.evaluate(async () => {
        const sales = (await window.__JADE_POS__.getSales()).filter((s) => s.sync_status === 'needs_review');
        const queue = await window.__JADE_POS__.getQueue();
        const product = (await window.__JADE_POS__.db.products.toArray()).find((p) => p.code === 'DEMO-004');
        return {
            saleCount: sales.length,
            stockReleased: sales[0]?.stock_released,
            queueStatus: queue[0]?.status,
            stock: Number(product.quantity),
        };
    });
    expect(afterTemporaryError).toEqual({
        saleCount: 1,
        stockReleased: true,
        queueStatus: 'needs_review',
        stock: stockBefore,
    });
    await expect(page.locator('[data-testid="queue-retry"]')).toHaveCount(1);
    await expect(page.locator('[data-testid="queue-dismiss"]')).toHaveCount(1);

    // Server recovers; Sync Now completes the retry and deducts stock once.
    mode = 'pass';
    await page.click('[data-testid="queue-sync-now"]');
    await expect(page.locator('[data-testid="queue-empty"]')).toBeVisible();
    await expect(page.locator('[data-testid="sync-badge"]')).toHaveAttribute('data-status', 'synced');
    const afterSync = await page.evaluate(async () => {
        const sales = await window.__JADE_POS__.getSales();
        const queue = await window.__JADE_POS__.getQueue();
        const product = (await window.__JADE_POS__.db.products.toArray()).find((p) => p.code === 'DEMO-004');
        return {
            syncedCount: sales.filter((s) => s.sync_status === 'synced').length,
            queueCount: queue.length,
            stockReleased: sales.find((s) => s.sync_status === 'synced')?.stock_released,
            stock: Number(product.quantity),
        };
    });
    expect(afterSync).toEqual({
        syncedCount: 1,
        queueCount: 0,
        stockReleased: false,
        stock: stockBefore - 1,
    });
});

test('checkout sheet fits a short phone without scrolling and keeps 48px targets', async ({ page }) => {
    await login(page);
    await openPos(page);
    await page.setViewportSize({ width: 360, height: 640 });

    await page.click('[data-testid="scanner-toggle"]');
    await page.fill('[data-testid="scanner-manual-input"]', 'DEMO-004');
    await page.click('[data-testid="scanner-manual-submit"]');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await page.click('[data-testid="open-checkout"]');
    await expect(page.locator('[data-testid="sheet-checkout"]')).toBeVisible();

    const metrics = await page.evaluate(() => {
        const sheet = document.querySelector('[data-testid="sheet-checkout"]');
        const body = sheet.querySelector('[data-sheet-body]');
        const rect = (sel) => {
            const r = document.querySelector(sel).getBoundingClientRect();
            return { top: Math.round(r.top), bottom: Math.round(r.bottom), w: Math.round(r.width), h: Math.round(r.height) };
        };
        const small = [...sheet.querySelectorAll('button')]
            .filter((el) => {
                const r = el.getBoundingClientRect();
                return r.width > 0 && r.height > 0 && (r.width < 48 || r.height < 48);
            })
            .map((el) => {
                const r = el.getBoundingClientRect();
                return { testid: el.dataset.testid || el.getAttribute('aria-label'), w: Math.round(r.width), h: Math.round(r.height) };
            });
        return {
            winH: window.innerHeight,
            bodyScroll: body.scrollHeight,
            bodyClient: body.clientHeight,
            complete: rect('[data-testid="complete-sale"]'),
            keypad: rect('[data-testid="checkout-keypad"]'),
            quickBills: rect('[data-testid="quick-bills"]'),
            small,
        };
    });

    expect(metrics.bodyScroll).toBeLessThanOrEqual(metrics.bodyClient + 2);
    expect(metrics.complete.bottom).toBeLessThanOrEqual(metrics.winH);
    expect(metrics.keypad.bottom).toBeLessThanOrEqual(metrics.winH);
    expect(metrics.quickBills.bottom).toBeLessThanOrEqual(metrics.winH);
    expect(metrics.small).toEqual([]);
});

test('mobile header gives tabs, mode toggle and sync badge room at 360px', async ({ page }) => {
    await login(page);
    await openPos(page);
    await page.setViewportSize({ width: 360, height: 640 });
    await page.click('[data-testid="tab-add"]');
    await expect(page.locator('[data-testid="tab-strip"] [data-action="tab-select"]')).toHaveCount(2);

    const header = await page.evaluate(() => {
        const rect = (el) => {
            const r = el.getBoundingClientRect();
            return { left: Math.round(r.left), right: Math.round(r.right), top: Math.round(r.top), bottom: Math.round(r.bottom), w: Math.round(r.width), h: Math.round(r.height) };
        };
        const strip = document.querySelector('[data-testid="tab-strip"]');
        const mode = document.querySelector('[data-testid="mode-toggle"]');
        const badge = document.querySelector('[data-testid="sync-badge"]');
        const controls = [...document.querySelectorAll('#pos-header button')];
        return {
            winW: window.innerWidth,
            strip: rect(strip),
            mode: rect(mode),
            badge: rect(badge),
            tabs: [...strip.querySelectorAll('button')].map(rect),
            stripOverflow: strip.scrollWidth - strip.clientWidth,
            overflow: document.documentElement.scrollWidth - window.innerWidth,
            small: controls.filter((el) => {
                const r = el.getBoundingClientRect();
                return r.width < 48 || r.height < 48;
            }).map((el) => el.dataset.testid || el.getAttribute('aria-label')),
        };
    });

    expect(header.overflow).toBeLessThanOrEqual(0);
    expect(header.strip.w).toBeLessThanOrEqual(header.winW);
    expect(header.stripOverflow).toBeLessThanOrEqual(0);
    expect(header.mode.right).toBeLessThanOrEqual(header.badge.left);
    expect(header.strip.bottom).toBeLessThanOrEqual(header.mode.top);
    expect(header.strip.bottom).toBeLessThanOrEqual(header.badge.top);
    expect(header.mode.right).toBeLessThanOrEqual(header.winW);
    expect(header.badge.right).toBeLessThanOrEqual(header.winW);
    for (const tab of header.tabs) {
        expect(tab.left).toBeGreaterThanOrEqual(0);
        expect(tab.right).toBeLessThanOrEqual(header.strip.right);
    }
    expect(header.small).toEqual([]);
});

test('POS shift cash count generates X and Z readings from the POS', async ({ page }) => {
    await login(page);
    await openPos(page);
    await page.setViewportSize({ width: 360, height: 640 });

    await page.click('[data-testid="open-shift"]');
    await expect(page.locator('[data-testid="sheet-shift"]')).toBeVisible();
    await expect(page.locator('[data-testid="shift-expected-cash"]')).toHaveText('₱0.00');
    await expect(page.locator('[data-testid="shift-expected-ewallet"]')).toHaveText('₱0.00');
    const sheetText = await page.locator('[data-testid="sheet-shift"]').innerText();
    const nextCounter = Number((sheetText.match(/Next Z #(\d+)/) || [])[1] || 1);

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(0);

    // Count 2 x ₱100 + 1 x ₱20 + 1 x ₱5 = ₱225.00.
    await page.fill('[data-testid="shift-count-100"]', '2');
    await page.fill('[data-testid="shift-count-20"]', '1');
    await page.fill('[data-testid="shift-count-5"]', '1');
    await page.fill('[data-testid="shift-ewallet"]', '0');
    await expect(page.locator('[data-testid="shift-cash-counted"]')).toHaveText('₱225.00');
    await expect(page.locator('[data-testid="shift-cash-variance"]')).toHaveText('+₱225.00');

    await page.click('[data-testid="shift-generate-x"]');
    await expect(page.locator('[data-testid="shift-reading-card"]')).toBeVisible();
    await expect(page.locator('[data-testid="shift-reading-type"]')).toHaveText('X-READING');
    await expect(page.locator('[data-testid="shift-reading-actual-cash"]')).toHaveText('₱225.00');
    await expect(page.locator('[data-testid="shift-reading-cash-variance"]')).toHaveText('+₱225.00');

    await page.click('[data-testid="shift-new-count"]');
    await expect(page.locator('[data-testid="shift-count-grid"]')).toBeVisible();
    await page.fill('[data-testid="shift-count-100"]', '3');
    await page.fill('[data-testid="shift-count-20"]', '1');
    await page.fill('[data-testid="shift-count-5"]', '1');
    await expect(page.locator('[data-testid="shift-cash-counted"]')).toHaveText('₱325.00');

    await page.click('[data-testid="shift-close-z"]');
    await expect(page.locator('[data-testid="shift-confirm-panel"]')).toBeVisible();
    await expect(page.locator('[data-testid="shift-confirm-panel"]')).toContainText(`Z-Reading #${nextCounter}`);
    await page.click('[data-testid="shift-confirm-z"]');

    await expect(page.locator('[data-testid="shift-reading-card"]')).toBeVisible();
    await expect(page.locator('[data-testid="shift-reading-type"]')).toHaveText(`Z-READING #${nextCounter}`);
    await expect(page.locator('[data-testid="shift-reading-z-counter"]')).toHaveText(`#${nextCounter}`);
    await expect(page.locator('[data-testid="shift-reading-actual-cash"]')).toHaveText('₱325.00');
    await expect(page.locator('[data-testid="shift-print"]')).toBeVisible();
    await page.click('[data-testid="shift-done"]');
    await expect(page.locator('[data-testid="sheet-shift"]')).toHaveCount(0);

    // Reopen to confirm the finalized Z-reading advanced the counter.
    await page.click('[data-testid="open-shift"]');
    await expect(page.locator('[data-testid="shift-count-grid"]')).toBeVisible();
    await expect(page.locator('[data-testid="sheet-shift"]')).toContainText(`Next Z #${nextCounter + 1}`);
});

test('receipt void controls are hidden without delete_sales permission', async ({ page }) => {
    await login(page, 'pos.cashier@test.com');
    await openPos(page);
    await scanProduct(page, 'DEMO-004');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await completeExactCashSale(page);

    await expect(page.locator('[data-testid="receipt-void-restricted"]'))
        .toHaveText('Void requires delete sales permission.');
    await expect(page.locator('[data-testid="receipt-void-section"]')).toHaveCount(0);
    await expect(page.locator('[data-testid="receipt-void"]')).toHaveCount(0);
    await expect(page.locator('[data-testid="receipt-void-open"]')).toHaveCount(0);

    const permissions = await page.evaluate(async () => {
        const res = await fetch('/app/pos/session', {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
        });
        const json = await res.json();
        return {
            sessionCanVoid: json.canVoidSales,
            stateCanVoid: window.__JADE_POS__.state.canVoidSales,
        };
    });
    expect(permissions).toEqual({ sessionCanVoid: false, stateCanVoid: false });
});

test('receipt void restores stock once and skips double restore from a stale receipt', async ({ page }) => {
    await login(page);
    await openPos(page);

    const before = await page.evaluate(async () => {
        const product = (await window.__JADE_POS__.getProducts()).find((p) => p.code === 'DEMO-004');
        return product.quantity;
    });
    const beforeServer = Number(queryDb().products.find((p) => p.product_code === 'DEMO-004').product_quantity);

    await scanProduct(page, 'DEMO-004');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await page.click('[data-testid="line-inc"]');
    await expect(page.locator('[data-testid="line-qty"]')).toHaveText('2');
    await completeExactCashSale(page);

    await page.waitForFunction(async () => {
        const sales = await window.__JADE_POS__.getSales();
        return sales.length === 1 && sales[0].sync_status === 'synced' && Boolean(sales[0].server_id);
    }, null, { timeout: 30000 });
    await expect(page.locator('[data-testid="receipt-sync-pill"]')).toContainText('Synced');

    // The void form stays collapsed on a fresh receipt until the user opens it.
    await expect(page.locator('[data-testid="receipt-void-section"]')).toHaveCount(0);
    await page.click('[data-testid="receipt-void-open"]');
    await expect(page.locator('[data-testid="receipt-void-section"]')).toBeVisible();

    const afterSale = await page.evaluate(async () => {
        const product = (await window.__JADE_POS__.getProducts()).find((p) => p.code === 'DEMO-004');
        const sale = (await window.__JADE_POS__.getSales())[0];
        window.__JADE_POS__.state.receipt = sale;
        return { quantity: product.quantity, sale };
    });
    expect(afterSale.quantity).toBeCloseTo(before - 2, 3);

    const serverAfterSale = queryDb();
    const serverProduct = serverAfterSale.products.find((p) => p.product_code === 'DEMO-004');
    expect(Number(serverProduct.product_quantity)).toBeCloseTo(beforeServer - 2, 3);
    const serverSale = serverAfterSale.sales.find((s) => s.client_uuid === afterSale.sale.client_uuid);
    expect(serverSale).toBeTruthy();
    expect(serverSale.status).toBe('Completed');

    await page.fill('[data-testid="receipt-void-reason"]', 'Customer cancellation');
    await page.click('[data-testid="receipt-void"]');
    await expect(page.locator('[data-testid="receipt-voided"]')).toContainText('Customer cancellation');
    await expect(page.locator('[data-testid="receipt-void-section"]')).toHaveCount(0);

    const afterVoid = await page.evaluate(async () => {
        const product = (await window.__JADE_POS__.getProducts()).find((p) => p.code === 'DEMO-004');
        const sale = (await window.__JADE_POS__.getSales())[0];
        return { quantity: product.quantity, status: sale.status };
    });
    expect(afterVoid.quantity).toBeCloseTo(before, 3);
    expect(afterVoid.status).toBe('Void');

    const serverAfterVoid = queryDb();
    expect(Number(serverAfterVoid.products.find((p) => p.product_code === 'DEMO-004').product_quantity))
        .toBeCloseTo(beforeServer, 3);
    const voidedSale = serverAfterVoid.sales.find((s) => s.id === serverSale.id);
    expect(voidedSale.status).toBe('Void');
    expect(voidedSale.void_reason).toBe('Customer cancellation');
    expect(serverAfterVoid.audits.filter((a) => Number(a.sale_id) === Number(serverSale.id))).toHaveLength(1);

    // Reopen the stale pre-void receipt. The second attempt must not restore stock again.
    await page.evaluate((sale) => window.__JADE_POS__.openReceiptSheet(sale), afterSale.sale);
    await expect(page.locator('[data-testid="receipt-void-open"]')).toBeVisible();
    await page.click('[data-testid="receipt-void-open"]');
    await expect(page.locator('[data-testid="receipt-void-section"]')).toBeVisible();
    await page.fill('[data-testid="receipt-void-reason"]', 'Second attempt');
    await page.click('[data-testid="receipt-void"]');
    await expect(page.locator('[data-testid="receipt-voided"]')).toBeVisible();

    const afterSecond = await page.evaluate(async () => {
        const product = (await window.__JADE_POS__.getProducts()).find((p) => p.code === 'DEMO-004');
        const sale = (await window.__JADE_POS__.getSales())[0];
        return { quantity: product.quantity, status: sale.status };
    });
    expect(afterSecond.quantity).toBeCloseTo(before, 3);
    expect(afterSecond.status).toBe('Void');

    const serverAfterSecond = queryDb();
    expect(Number(serverAfterSecond.products.find((p) => p.product_code === 'DEMO-004').product_quantity))
        .toBeCloseTo(beforeServer, 3);
    const stillVoided = serverAfterSecond.sales.find((s) => s.id === serverSale.id);
    expect(stillVoided.void_reason).toBe('Customer cancellation');
    expect(serverAfterSecond.audits.filter((a) => Number(a.sale_id) === Number(serverSale.id))).toHaveLength(1);
});

test('held-cart resume auto-parks the current cart with a pricing snapshot', async ({ page }) => {
    await login(page);
    await openPos(page);

    await scanProduct(page, 'DEMO-004');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    const first = await page.evaluate(async () => {
        const { state } = window.__JADE_POS__;
        const tabs = await window.__JADE_POS__.getTabs();
        const active = tabs.find((tab) => tab.id === state.activeTabId);
        const product = (await window.__JADE_POS__.getProducts()).find((p) => p.code === 'DEMO-004');
        return {
            tabId: active.id,
            lineId: active.items[0].lineId,
            productId: product.id,
            price: product.price,
        };
    });
    expect(first.price).toBeCloseTo(15, 2);

    await page.click('[data-testid="park-cart"]');
    await expect(page.locator('[data-testid="held-badge"]')).toContainText('1');
    await expect(page.locator('[data-testid="cart-empty"]')).toBeVisible();

    const parked = await page.evaluate(async (tabId) => {
        const { state } = window.__JADE_POS__;
        const tabs = await window.__JADE_POS__.getTabs();
        return {
            held: tabs.find((tab) => tab.id === tabId),
            active: tabs.find((tab) => tab.id === state.activeTabId),
        };
    }, first.tabId);
    expect(parked.held.held).toBe(true);
    expect(parked.held.pricing_snapshot).toEqual({
        [first.lineId]: { price: 15, sub_total: 15 },
    });
    expect(parked.active).toBeTruthy();
    expect(parked.active.id).not.toBe(first.tabId);
    expect(parked.active.held).toBe(false);

    // Simulate a price change while the first cart is held.
    await page.evaluate(async (productId) => {
        const db = window.__JADE_POS__.db;
        const product = await db.products.get(String(productId));
        const units = (product.units || []).map((unit) => ({ ...unit, b2c_price: 18 }));
        await db.products.update(String(productId), { price: 18, units });
        await window.__JADE_POS__.reloadLocal();
        window.__JADE_POS__.renderAll();
    }, first.productId);

    await scanProduct(page, 'DEMO-RICE');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    const second = await page.evaluate(async () => {
        const { state } = window.__JADE_POS__;
        const tabs = await window.__JADE_POS__.getTabs();
        const active = tabs.find((tab) => tab.id === state.activeTabId);
        return { tabId: active.id, lineId: active.items[0].lineId };
    });

    await page.click('[data-testid="held-badge"]');
    await expect(page.locator('[data-testid="scanner-toast"]')).toContainText('Prices changed while held');

    const resumed = await page.evaluate(async ({ firstTabId, secondTabId }) => {
        const { state } = window.__JADE_POS__;
        const tabs = await window.__JADE_POS__.getTabs();
        return {
            activeId: state.activeTabId,
            resumed: tabs.find((tab) => tab.id === firstTabId),
            autoParked: tabs.find((tab) => tab.id === secondTabId),
        };
    }, { firstTabId: first.tabId, secondTabId: second.tabId });

    expect(resumed.activeId).toBe(first.tabId);
    expect(resumed.resumed.held).toBe(false);
    expect(resumed.resumed.pricing_snapshot).toBeNull();
    expect(resumed.autoParked.held).toBe(true);
    expect(resumed.autoParked.pricing_snapshot).toEqual({
        [second.lineId]: { price: 55, sub_total: 55 },
    });
    await expect(page.locator('[data-testid="cart-line"]')).toContainText('Instant Noodles');
    await expect(page.locator('[data-testid="line-total"]')).toHaveText('₱18.00');
});

test('Utang checkout links the selected customer and the sale appears on the Utang page', async ({ page }) => {
    await login(page);
    await openPos(page);
    await page.waitForFunction(
        () => window.__JADE_POS__?.state?.customers?.some((customer) => customer.customer_name === 'Aling Nena'),
        null,
        { timeout: 30000 },
    );

    await scanProduct(page, 'DEMO-004');
    await expect(page.locator('[data-testid="cart-line"]')).toHaveCount(1);
    await page.click('[data-testid="open-checkout"]');
    await expect(page.locator('[data-testid="sheet-checkout"]')).toBeVisible();

    await page.click('[data-testid="toggle-split"]');
    await page.selectOption('[data-testid="split-method-0"]', 'Store Credit');
    await page.click('[data-testid="quick-bill-exact"]');

    await expect(page.locator('[data-testid="checkout-customer"]')).toBeVisible();
    await expect(page.locator('[data-testid="checkout-customer-error"]')).toBeVisible();
    await expect(page.locator('[data-testid="complete-sale"]')).toBeDisabled();

    await page.click('[data-testid="checkout-customer-select"]');
    await expect(page.locator('[data-testid="checkout-customer-picker"]')).toBeVisible();
    await page.fill('[data-testid="checkout-customer-search"]', 'Nena');
    const option = page.locator('[data-testid="checkout-customer-options"] [data-action="customer-select"]').filter({ hasText: 'Aling Nena' });
    await expect(option).toBeVisible();
    await option.click();

    await expect(page.locator('[data-testid="checkout-customer-name"]')).toHaveText('Aling Nena');
    await expect(page.locator('[data-testid="checkout-customer-error"]')).toHaveCount(0);
    await expect(page.locator('[data-testid="complete-sale"]')).toBeEnabled();

    const requestPromise = page.waitForRequest((req) => req.url().includes('/api/v1/sync/sales') && req.method() === 'POST');
    await page.click('[data-testid="complete-sale"]');
    const payload = (await requestPromise).postDataJSON();
    expect(payload.customer_id).toBeGreaterThan(0);
    expect(payload.payments).toEqual([{ method: 'Store Credit', amount: 15 }]);
    expect(payload.paid_amount).toBe(0);

    await expect(page.locator('[data-testid="sheet-receipt"]')).toBeVisible();
    await expect(page.locator('[data-testid="receipt-customer"]')).toHaveText('Aling Nena');
    await expect(page.locator('[data-testid="receipt-due"]')).toHaveText('₱15.00');

    await page.waitForFunction(async () => {
        const sales = await window.__JADE_POS__.getSales();
        return sales.length === 1 && sales[0].sync_status === 'synced';
    }, null, { timeout: 30000 });
    const syncedSale = await page.evaluate(async () => (await window.__JADE_POS__.getSales())[0]);
    expect(syncedSale.customer_name).toBe('Aling Nena');
    expect(syncedSale.due).toBe(15);

    const dbSales = queryDb().sales.filter((sale) => sale.client_uuid === syncedSale.client_uuid);
    expect(dbSales).toHaveLength(1);

    await page.goto(`/utang/${syncedSale.customer_id}`);
    await expect(page.locator('body')).toContainText('Aling Nena');
    await expect(page.locator('body')).toContainText('Utang sale');
    await expect(page.locator('body')).toContainText('₱15.00');
});
