import { uuid } from './format.js';

export const SYNC_STATUS = {
    PENDING: 'pending',
    SYNCED: 'synced',
    NEEDS_REVIEW: 'needs_review',
};

const VAT_FIELDS = ['vatable_sales', 'vat_exempt_sales', 'zero_rated_sales', 'vat_amount'];

export function createInitialSyncMetadata(now = Date.now()) {
    return {
        sync_status: SYNC_STATUS.PENDING,
        server_invoice_number: null,
        retry_count: 0,
        queued_at: now,
    };
}

/**
 * Attach a client_temp_ref without replacing a ref that is already present.
 */
export function attachClientTempRef(payload, clientTempRef) {
    const existing = typeof payload?.client_temp_ref === 'string' ? payload.client_temp_ref.trim() : '';
    if (existing !== '') {
        return { ...payload, client_temp_ref: existing };
    }
    return { ...payload, client_temp_ref: clientTempRef };
}

export function createQueuedSaleRecord(saleRecord, { clientTempRef = null, now = Date.now() } = {}) {
    const ref = saleRecord?.client_temp_ref || clientTempRef || uuid();
    return {
        ...saleRecord,
        client_temp_ref: ref,
        ...createInitialSyncMetadata(now),
    };
}

/**
 * Pricing already clamps percentage discounts at 100%. Send the same value so
 * server validation does not reject a sale whose local total already used 100%.
 */
export function normalizeQueuedPayloadPercentDiscounts(payload = {}) {
    if (!Array.isArray(payload.items)) return payload;
    let changed = false;
    const items = payload.items.map((item) => {
        if (!item || typeof item !== 'object' || item.discount_type !== 'percentage') return item;
        const raw = item.discount;
        if (raw === null || raw === undefined || raw === '') return item;
        const value = Number(raw);
        if (Number.isFinite(value) && value >= 0 && value <= 100) return item;
        changed = true;
        return { ...item, discount: value > 100 || value === Infinity ? 100 : 0 };
    });
    return changed ? { ...payload, items } : payload;
}

export function createSyncQueueEntry({ clientUuid, payload, clientTempRef, createdAt = new Date().toISOString() }) {
    const payloadWithRef = attachClientTempRef(normalizeQueuedPayloadPercentDiscounts(payload || {}), clientTempRef || uuid());
    return {
        client_uuid: clientUuid,
        client_temp_ref: payloadWithRef.client_temp_ref,
        type: 'sale',
        payload: payloadWithRef,
        status: 'pending',
        attempts: 0,
        next_attempt_at: 0,
        last_error: null,
        created_at: createdAt,
        updated_at: createdAt,
    };
}

export function resolveClientTempRef(entry, sale = null) {
    return entry?.client_temp_ref
        || entry?.payload?.client_temp_ref
        || sale?.client_temp_ref
        || entry?.client_uuid
        || null;
}

export function buildSyncPayload(entry, sale = null) {
    const clientTempRef = resolveClientTempRef(entry, sale);
    const payload = normalizeQueuedPayloadPercentDiscounts(entry?.payload || {});
    return {
        clientTempRef,
        payload: attachClientTempRef(payload, clientTempRef),
    };
}

export function isNeedsReviewStatus(status) {
    return status >= 400 && status < 500 && status !== 401 && status !== 408 && status !== 429;
}

function extractVatFields(attributes = {}) {
    const fields = {};
    for (const key of VAT_FIELDS) {
        const value = attributes?.[key];
        if (value === null || value === undefined || value === '') continue;
        const numeric = Number(value);
        if (Number.isFinite(numeric)) fields[key] = numeric;
    }
    return fields;
}

export function buildSyncSuccessUpdate(sale, responseSale = {}, syncedAt = new Date().toISOString()) {
    const attributes = responseSale?.attributes || responseSale || {};
    const invoiceNumber = attributes.invoice_number ?? responseSale?.invoice_number ?? sale?.server_invoice_number ?? null;
    return {
        sync_status: SYNC_STATUS.SYNCED,
        server_id: responseSale?.id ? String(responseSale.id) : (sale?.server_id ? String(sale.server_id) : null),
        server_reference: attributes.reference || sale?.server_reference || null,
        server_invoice_number: invoiceNumber == null ? null : String(invoiceNumber),
        synced_at: syncedAt,
        error: null,
        ...extractVatFields(attributes),
    };
}

export function buildSyncFailureUpdate(sale, {
    message = 'Sync failed',
    clientTempRef = null,
    needsReview = false,
} = {}) {
    const preservedRef = sale?.client_temp_ref || clientTempRef;
    const update = {
        sync_status: needsReview ? SYNC_STATUS.NEEDS_REVIEW : SYNC_STATUS.PENDING,
        retry_count: Math.max(0, Number(sale?.retry_count || 0) + 1),
        error: message || 'Sync failed',
    };
    if (preservedRef) update.client_temp_ref = preservedRef;
    return update;
}

export function isSyncedSale(sale) {
    const invoice = String(sale?.server_invoice_number ?? '').trim();
    return sale?.sync_status === SYNC_STATUS.SYNCED && invoice !== '';
}

export function pendingSlipRef(sale) {
    return String(sale?.client_temp_ref || sale?.client_uuid || '').slice(0, 8);
}

export function saleDisplayReference(sale) {
    if (isSyncedSale(sale)) {
        return {
            pending: false,
            label: 'SI #',
            value: String(sale.server_invoice_number),
            shortRef: '',
        };
    }
    const shortRef = pendingSlipRef(sale);
    return {
        pending: true,
        label: 'Pending Slip',
        value: shortRef,
        shortRef,
    };
}

export function receiptUrlForSale(sale) {
    if (isSyncedSale(sale) && sale?.server_id) {
        return `/sales/${encodeURIComponent(String(sale.server_id))}/receipt`;
    }
    return null;
}
