import test from 'node:test';
import assert from 'node:assert/strict';

import {
    buildSyncFailureUpdate,
    buildSyncPayload,
    buildSyncSuccessUpdate,
    createInitialSyncMetadata,
    createQueuedSaleRecord,
    createSyncQueueEntry,
    isNeedsReviewStatus,
    isSyncedSale,
    receiptUrlForSale,
    saleDisplayReference,
} from '../../resources/js/pos/queue.js';

const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

function baseSale(overrides = {}) {
    return {
        client_uuid: '11111111-1111-4111-8111-111111111111',
        receipt_number: 'OFFLINE-20261223-1234',
        created_at: '2026-12-23T01:00:00.000Z',
        total: 100,
        ...overrides,
    };
}

test('enqueue assigns a UUID client_temp_ref and pending sync metadata', () => {
    const now = 1790000000000;
    const sale = createQueuedSaleRecord(baseSale(), { now });

    assert.match(sale.client_temp_ref, UUID_RE);
    assert.equal(sale.sync_status, 'pending');
    assert.equal(sale.server_invoice_number, null);
    assert.equal(sale.retry_count, 0);
    assert.equal(sale.queued_at, now);
    assert.deepEqual(createInitialSyncMetadata(now), {
        sync_status: 'pending',
        server_invoice_number: null,
        retry_count: 0,
        queued_at: now,
    });

    const entry = createSyncQueueEntry({
        clientUuid: sale.client_uuid,
        clientTempRef: sale.client_temp_ref,
        payload: { client_uuid: sale.client_uuid },
        createdAt: sale.created_at,
    });

    assert.equal(entry.client_temp_ref, sale.client_temp_ref);
    assert.equal(entry.payload.client_temp_ref, sale.client_temp_ref);
    assert.equal(entry.status, 'pending');
    assert.equal(entry.attempts, 0);
});

test('failed sync retries retain the exact same client_temp_ref', () => {
    const sale = createQueuedSaleRecord(baseSale(), { now: 100 });
    const entry = createSyncQueueEntry({
        clientUuid: sale.client_uuid,
        clientTempRef: sale.client_temp_ref,
        payload: { client_uuid: sale.client_uuid },
        createdAt: sale.created_at,
    });
    const originalRef = sale.client_temp_ref;

    const firstFailure = buildSyncFailureUpdate(sale, {
        message: 'Network unavailable',
        clientTempRef: entry.client_temp_ref,
    });
    assert.equal(firstFailure.sync_status, 'pending');
    assert.equal(firstFailure.retry_count, 1);
    assert.equal(firstFailure.client_temp_ref, originalRef);

    const firstRetrySale = { ...sale, ...firstFailure };
    const retryPayload = buildSyncPayload(entry, firstRetrySale);
    assert.equal(retryPayload.clientTempRef, originalRef);
    assert.equal(retryPayload.payload.client_temp_ref, originalRef);

    const secondFailure = buildSyncFailureUpdate(firstRetrySale, {
        message: 'Request failed (500)',
        clientTempRef: retryPayload.clientTempRef,
    });
    assert.equal(secondFailure.sync_status, 'pending');
    assert.equal(secondFailure.retry_count, 2);
    assert.equal(secondFailure.client_temp_ref, originalRef);
    assert.equal(secondFailure.server_invoice_number, undefined);
});

test('successful sync stores server_invoice_number, VAT fields, and marks synced', () => {
    const sale = createQueuedSaleRecord(baseSale(), { now: 100 });
    const update = buildSyncSuccessUpdate(sale, {
        id: '9001',
        attributes: {
            reference: 'SYNC',
            invoice_number: 'T1-INV-000001',
            vatable_sales: '100.00',
            vat_exempt_sales: '0.00',
            zero_rated_sales: '0.00',
            vat_amount: '12.00',
        },
    }, '2026-12-23T02:00:00.000Z');

    assert.equal(update.sync_status, 'synced');
    assert.equal(update.server_id, '9001');
    assert.equal(update.server_invoice_number, 'T1-INV-000001');
    assert.equal(update.vatable_sales, 100);
    assert.equal(update.vat_exempt_sales, 0);
    assert.equal(update.zero_rated_sales, 0);
    assert.equal(update.vat_amount, 12);
    assert.equal(update.synced_at, '2026-12-23T02:00:00.000Z');
    assert.equal(update.client_temp_ref, undefined);

    const synced = { ...sale, ...update };
    assert.equal(isSyncedSale(synced), true);
    assert.deepEqual(saleDisplayReference(synced), {
        pending: false,
        label: 'SI #',
        value: 'T1-INV-000001',
        shortRef: '',
    });
    assert.equal(receiptUrlForSale(synced), '/sales/9001/receipt');
});

test('422 marks needs_review while preserving the idempotency reference', () => {
    const sale = createQueuedSaleRecord(baseSale(), { now: 100 });
    assert.equal(isNeedsReviewStatus(422), true);
    assert.equal(isNeedsReviewStatus(500), false);
    assert.equal(isNeedsReviewStatus(0), false);

    const update = buildSyncFailureUpdate(sale, {
        message: 'Invalid item',
        clientTempRef: sale.client_temp_ref,
        needsReview: true,
    });
    assert.equal(update.sync_status, 'needs_review');
    assert.equal(update.client_temp_ref, sale.client_temp_ref);
    assert.equal(update.retry_count, 1);

    const pending = saleDisplayReference(sale);
    assert.equal(pending.pending, true);
    assert.equal(pending.label, 'Pending Slip');
    assert.equal(pending.shortRef, sale.client_temp_ref.slice(0, 8));
    assert.equal(receiptUrlForSale(sale), null);
});

test('percentage item discounts above 100 are clamped before sync validation', () => {
    const entry = createSyncQueueEntry({
        clientUuid: '11111111-1111-4111-8111-111111111111',
        clientTempRef: '22222222-2222-4222-8222-222222222222',
        payload: {
            client_uuid: '11111111-1111-4111-8111-111111111111',
            items: [
                { product_id: 1, quantity: 1, discount: 150, discount_type: 'percentage' },
                { product_id: 2, quantity: 1, discount: 25, discount_type: 'percentage' },
                { product_id: 3, quantity: 1, discount: 150, discount_type: 'fixed' },
                { product_id: 4, quantity: 1, discount: Infinity, discount_type: 'percentage' },
            ],
        },
    });

    assert.equal(entry.payload.items[0].discount, 100);
    assert.equal(entry.payload.items[1].discount, 25);
    assert.equal(entry.payload.items[2].discount, 150);
    assert.equal(entry.payload.items[3].discount, 100);

    const legacyEntry = {
        client_uuid: '33333333-3333-4333-8333-333333333333',
        client_temp_ref: '44444444-4444-4444-8444-444444444444',
        payload: {
            client_uuid: '33333333-3333-4333-8333-333333333333',
            items: [{ product_id: 1, quantity: 1, discount: 250, discount_type: 'percentage' }],
        },
    };
    const retry = buildSyncPayload(legacyEntry);
    assert.equal(retry.payload.items[0].discount, 100);
    assert.equal(legacyEntry.payload.items[0].discount, 250);
});
