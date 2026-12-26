import { db, getMeta, setMeta, mapProduct, mapUnit, mapSetting, mapCustomer } from './db.js';
import { round3 } from './format.js';
import {
    buildSyncFailureUpdate,
    buildSyncPayload,
    buildSyncSuccessUpdate,
    isNeedsReviewStatus,
} from './queue.js';

const PAGE_LIMIT = 200;
const MAX_BACKOFF_MS = 60000;

function saleBaseQuantities(sale) {
    const quantities = {};
    for (const item of sale?.items || []) {
        if (item.is_misc || item.product_id === null || item.product_id === undefined) continue;
        const id = String(item.product_id);
        quantities[id] = (quantities[id] || 0) + Number(item.base_quantity || 0);
    }
    return quantities;
}

export async function adjustLocalStockForSale(sale, sign, timestamp) {
    const quantities = saleBaseQuantities(sale);
    for (const [id, qty] of Object.entries(quantities)) {
        if (!(qty > 0)) continue;
        const product = await db.products.get(id);
        if (!product) continue;
        const next = Number(product.quantity || 0) + sign * qty;
        await db.products.update(id, {
            quantity: round3(sign < 0 ? Math.max(0, next) : next),
            updated_at: timestamp,
        });
    }
}

export function createSyncEngine({ api, onChange }) {
    const state = {
        online: navigator.onLine,
        syncing: false,
        queueCount: 0,
        needsReview: 0,
        lastError: null,
        status: 'synced',
    };

    let running = null;
    let intervalId = null;
    let started = false;

    function getState() {
        return { ...state };
    }

    function computeStatus() {
        if (state.syncing) return 'syncing';
        if (!state.online) return 'offline';
        if (state.needsReview > 0 || state.lastError) return 'issue';
        return state.queueCount > 0 ? 'syncing' : 'synced';
    }

    function emit() {
        state.status = computeStatus();
        onChange(getState());
    }

    function badgeText() {
        if (!state.online || state.status === 'offline') {
            return `Offline • ${state.queueCount} queued`;
        }
        if (state.status === 'issue' || state.needsReview > 0 || state.lastError) {
            return 'Sync error';
        }
        return 'Online';
    }

    async function refreshQueueCount() {
        const entries = await db.sync_queue.toArray();
        state.queueCount = entries.length;
        state.needsReview = entries.filter((e) => e.status === 'needs_review').length;
    }

    async function pendingBaseByProduct() {
        const map = {};
        const unsynced = await db.sales.filter((s) => s.sync_status !== 'synced'
            && s.sync_status !== 'dismissed'
            && s.sync_status !== 'voided'
            && s.sync_status !== 'needs_review'
            && !s.stock_released
            && !s.voided_at).toArray();
        for (const sale of unsynced) {
            for (const item of sale.items || []) {
                if (item.is_misc || item.product_id === null || item.product_id === undefined) continue;
                const id = String(item.product_id);
                map[id] = (map[id] || 0) + Number(item.base_quantity ?? 0);
            }
        }
        return map;
    }

    async function storeProduct(item, pendingByProduct) {
        const a = item.attributes || {};
        const id = String(item.id);
        if (a.deleted_at) {
            await db.products.delete(id);
            return;
        }
        const product = mapProduct(item);
        const pending = pendingByProduct[id] || 0;
        product.quantity = round3(Math.max(0, product.server_quantity - pending));
        await db.products.put(product);
    }

    async function storeUnit(item) {
        const a = item.attributes || {};
        const id = String(item.id);
        if (a.deleted_at) {
            await db.units.delete(id);
            return;
        }
        await db.units.put(mapUnit(item));
    }

    async function storeCustomer(item) {
        const a = item.attributes || {};
        const id = String(item.id);
        if (a.deleted_at) {
            await db.customers.delete(id);
            return;
        }
        await db.customers.put(mapCustomer(item));
    }

    async function storeSetting(item) {
        const a = item.attributes || {};
        if (a.deleted_at) {
            await db.settings.delete(String(item.id));
            return;
        }
        await db.settings.put(mapSetting(item));
    }

    async function pullResource(resource, storeFn) {
        const cursorKey = `cursor_${resource}`;
        const updatedSince = await getMeta(cursorKey, null);
        let cursor = null;
        let serverTime = null;
        let guard = 0;

        do {
            const query = { limit: PAGE_LIMIT };
            if (updatedSince) query.updated_since = updatedSince;
            if (cursor) query.cursor = cursor;

            const json = await api.get(`/${resource}`, query);
            if (json?.meta?.server_time) serverTime = json.meta.server_time;

            for (const item of json?.data || []) {
                await storeFn(item);
            }

            cursor = json?.meta?.next_cursor || null;
            guard += 1;
        } while (cursor && guard < 500);

        if (serverTime) {
            await setMeta(cursorKey, serverTime);
        }
    }

    async function pullAll() {
        await pullResource('units', storeUnit);
        await pullResource('settings', storeSetting);
        await pullResource('customers', storeCustomer);
        const pendingByProduct = await pendingBaseByProduct();
        await pullResource('products', (item) => storeProduct(item, pendingByProduct));
    }

    async function pushQueue({ force = false } = {}) {
        const entries = await db.sync_queue.orderBy('created_at').toArray();
        const now = Date.now();

        for (const entry of entries) {
            if (!force && (entry.status === 'needs_review'
                || (entry.next_attempt_at && entry.next_attempt_at > now))) continue;

            const localSale = await db.sales.get(entry.client_uuid);
            const { clientTempRef, payload } = buildSyncPayload(entry, localSale);
            const syncHeaders = clientTempRef ? { 'Idempotency-Key': clientTempRef } : null;

            try {
                const json = await api.post('/sales', payload, { headers: syncHeaders });
                const sale = json?.data || {};
                const successUpdate = buildSyncSuccessUpdate(localSale, sale);
                await db.transaction('rw', db.sales, db.sync_queue, db.products, async () => {
                    if (localSale?.stock_released) {
                        await adjustLocalStockForSale(localSale, -1, new Date().toISOString());
                    }
                    await db.sales.update(entry.client_uuid, { ...successUpdate, stock_released: false });
                    await db.sync_queue.delete(entry.client_uuid);
                });
            } catch (err) {
                const attempts = (entry.attempts || 0) + 1;
                const status = err?.status || 0;
                const rejected = isNeedsReviewStatus(status);
                const wasNeedsReview = entry.status === 'needs_review';
                const keepNeedsReview = rejected || wasNeedsReview;
                const failureUpdate = buildSyncFailureUpdate(localSale, {
                    message: err?.message || 'Sync failed',
                    clientTempRef,
                    needsReview: keepNeedsReview,
                });
                const nowIso = new Date().toISOString();

                if (keepNeedsReview) {
                    const releaseStock = !localSale?.stock_released;
                    await db.transaction('rw', db.sales, db.sync_queue, db.products, async () => {
                        if (releaseStock) {
                            await adjustLocalStockForSale(localSale, 1, nowIso);
                        }
                        await db.sync_queue.update(entry.client_uuid, {
                            status: 'needs_review',
                            attempts,
                            last_error: err.message,
                            updated_at: nowIso,
                        });
                        await db.sales.update(entry.client_uuid, { ...failureUpdate, stock_released: true });
                    });
                    state.lastError = rejected
                        ? `Sale rejected: ${err.message}`
                        : (status === 401 ? 'Session expired. Sign in again to sync.' : `Sync failed: ${err.message}`);
                    if (rejected) continue;
                    break;
                }

                const delay = Math.min(MAX_BACKOFF_MS, 1000 * 2 ** Math.min(attempts, 6));
                await db.transaction('rw', db.sales, db.sync_queue, async () => {
                    await db.sync_queue.update(entry.client_uuid, {
                        attempts,
                        next_attempt_at: Date.now() + delay,
                        last_error: err.message,
                        updated_at: nowIso,
                    });
                    await db.sales.update(entry.client_uuid, failureUpdate);
                });
                state.lastError = status === 401
                    ? 'Session expired. Sign in again to sync.'
                    : `Sync failed: ${err.message}`;
                break;
            }
        }

        await refreshQueueCount();
    }

    async function runSync({ pull = true, push = true, force = false } = {}) {
        if (running) return running;

        running = (async () => {
            state.syncing = true;
            await refreshQueueCount();
            emit();

            try {
                if (!navigator.onLine) {
                    state.online = false;
                    return;
                }
                state.online = true;

                if (push) await pushQueue({ force });
                if (pull) await pullAll();

                await refreshQueueCount();
                if (state.needsReview === 0 && state.queueCount === 0) {
                    state.lastError = null;
                } else if (state.needsReview > 0) {
                    state.lastError = state.lastError || 'Some sales need review.';
                }
            } catch (err) {
                state.lastError = err?.status === 401
                    ? 'Session expired. Sign in again to sync.'
                    : err?.message || 'Sync failed';
            } finally {
                state.syncing = false;
                await refreshQueueCount();
                emit();
            }
        })();

        try {
            await running;
        } finally {
            running = null;
        }
    }

    async function handleOnline() {
        try {
            state.online = true;
            await db.sync_queue.filter((e) => e.status !== 'needs_review').modify({ next_attempt_at: 0 });
            emit();
            await runSync();
        } catch (err) {
            state.online = true;
            state.lastError = err?.message || 'Sync failed';
            emit();
        }
    }

    function handleOffline() {
        state.online = false;
        emit();
    }

    function start() {
        if (started) return;
        started = true;
        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);

        intervalId = window.setInterval(async () => {
            try {
                if (!navigator.onLine || running) return;
                const due = await db.sync_queue
                    .filter((e) => e.status !== 'needs_review' && (!e.next_attempt_at || e.next_attempt_at <= Date.now()))
                    .count();
                if (due > 0) {
                    await runSync();
                }
            } catch (err) {
                state.lastError = err?.message || 'Sync failed';
                emit();
            }
        }, 15000);
    }

    function stop() {
        if (intervalId !== null) {
            window.clearInterval(intervalId);
            intervalId = null;
        }
        window.removeEventListener('online', handleOnline);
        window.removeEventListener('offline', handleOffline);
        started = false;
    }

    return {
        start,
        stop,
        runSync,
        pullAll,
        pushQueue,
        refreshQueueCount,
        getState,
        badgeText,
        emit,
    };
}
