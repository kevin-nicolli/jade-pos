import Dexie from 'dexie';

export const DB_NAME = 'jade_pos_db';

export const db = new Dexie(DB_NAME);

db.version(1).stores({
    products: 'id, product_code, updated_at',
    units: 'id, short_name',
    settings: 'id',
    carts: 'id, created_at, updated_at',
    sales: 'client_uuid, created_at, sync_status',
    sync_queue: 'client_uuid, status, next_attempt_at, created_at',
    meta: 'key',
});

db.version(2).stores({
    products: 'id, product_code, updated_at',
    units: 'id, short_name',
    settings: 'id',
    customers: 'id, customer_name, customer_type, updated_at',
    carts: 'id, created_at, updated_at',
    sales: 'client_uuid, created_at, sync_status',
    sync_queue: 'client_uuid, status, next_attempt_at, created_at',
    meta: 'key',
});

db.version(3).stores({
    products: 'id, product_code, updated_at',
    units: 'id, short_name',
    settings: 'id',
    customers: 'id, customer_name, customer_type, updated_at',
    carts: 'id, created_at, updated_at',
    sales: 'client_uuid, created_at, sync_status, client_temp_ref',
    sync_queue: 'client_uuid, status, next_attempt_at, created_at, client_temp_ref',
    meta: 'key',
});

db.version(4).stores({
    products: 'id, product_code, updated_at',
    units: 'id, short_name',
    settings: 'id',
    customers: 'id, customer_name, customer_type, updated_at',
    carts: 'id, created_at, updated_at',
    sales: 'client_uuid, created_at, sync_status, client_temp_ref',
    sync_queue: 'client_uuid, status, next_attempt_at, created_at, client_temp_ref',
    meta: 'key',
    shared_inbox: '++id, client_uuid, status, created_at',
});

export async function getMeta(key, fallback = null) {
    const row = await db.meta.get(key);
    return row ? row.value : fallback;
}

export async function setMeta(key, value) {
    await db.meta.put({ key, value });
}

/**
 * Clear local offline sales and queued uploads after a server-side data sweep.
 * Products, units, settings, and customers stay cached.
 */
export async function clearOfflineSalesCache() {
    await db.transaction('rw', db.sales, db.sync_queue, async () => {
        await db.sync_queue.clear();
        await db.sales.clear();
    });
}

export function mapProduct(item) {
    const a = item.attributes || {};
    return {
        id: String(item.id),
        name: a.product_name || '',
        code: a.product_code || '',
        barcode: a.product_code || '',
        category_id: a.category_id ?? null,
        price: Number(a.price ?? a.product_price ?? 0),
        cost: Number(a.product_cost ?? 0),
        wholesale_price: (a.wholesale_price ?? a.product_wholesale_price) === null || (a.wholesale_price ?? a.product_wholesale_price) === undefined
            ? null
            : Number(a.wholesale_price ?? a.product_wholesale_price),
        min_wholesale: a.product_minimum_purchase_as_wholesale ?? null,
        unit: a.product_unit || 'pc',
        base_unit_id: a.base_unit_id ?? null,
        server_quantity: Number(a.product_quantity ?? 0),
        quantity: Number(a.product_quantity ?? 0),
        stock_alert: a.product_stock_alert ?? null,
        tax_rate: Number(a.product_order_tax ?? 0),
        tax_type: Number(a.product_tax_type ?? 0),
        tax_class: ['vatable', 'vat_exempt', 'zero_rated'].includes(String(a.tax_class || '').toLowerCase())
            ? String(a.tax_class).toLowerCase()
            : 'vatable',
        is_basic_necessity: Boolean(a.is_basic_necessity),
        is_20pct_sc_pwd_eligible: a.is_20pct_sc_pwd_eligible === null || a.is_20pct_sc_pwd_eligible === undefined
            ? !Boolean(a.is_basic_necessity)
            : Boolean(a.is_20pct_sc_pwd_eligible),
        note: a.product_note || '',
        image: a.product_image || '/images/fallback_product_image.png',
        units: (a.product_units || []).map((u) => ({
            unit_id: u.unit_id,
            short_name: u.short_name || '',
            name: u.name || u.short_name || '',
            conversion_factor: Number(u.conversion_factor ?? 1),
            b2c_price: u.b2c_price !== null && u.b2c_price !== undefined ? Number(u.b2c_price) : null,
            b2b_price: u.b2b_price !== null && u.b2b_price !== undefined ? Number(u.b2b_price) : null,
            b2b_min_qty: u.b2b_min_qty !== null && u.b2b_min_qty !== undefined ? Number(u.b2b_min_qty) : null,
            is_default: Boolean(u.is_default),
            allow_decimal: Boolean(u.allow_decimal),
        })),
        updated_at: a.updated_at || null,
        deleted_at: null,
    };
}

export function mapUnit(item) {
    const a = item.attributes || {};
    return {
        id: String(item.id),
        name: a.name || '',
        short_name: a.short_name || '',
        conversion_factor: Number(a.conversion_factor ?? 1),
        allow_decimal: Boolean(a.allow_decimal),
        is_active: a.is_active !== false,
        updated_at: a.updated_at || null,
        deleted_at: null,
    };
}

export function mapSetting(item) {
    const a = item.attributes || {};
    return {
        id: String(item.id),
        company_name: a.company_name || 'Jade POS',
        company_email: a.company_email || '',
        company_phone: a.company_phone || '',
        company_address: a.company_address || '',
        company_logo: a.company_logo || null,
        receipt_show_logo: a.receipt_show_logo !== false && a.receipt_show_logo !== 0 && a.receipt_show_logo !== '0',
        footer_text: a.footer_text || '',
        enable_order_tax: Boolean(a.enable_order_tax),
        enable_order_discount: Boolean(a.enable_order_discount),
        enable_shipping: Boolean(a.enable_shipping),
        enable_b2b: a.enable_b2b !== false,
        default_sale_channel: (a.default_sale_channel || 'b2c').toLowerCase() === 'b2b' ? 'b2b' : 'b2c',
        tax_type: ['vat', 'non_vat'].includes(String(a.tax_type || '').toLowerCase()) ? String(a.tax_type).toLowerCase() : 'vat',
        currency: a.currency || null,
        updated_at: a.updated_at || null,
    };
}

export function mapCustomer(item) {
    const a = item.attributes || {};
    const type = String(a.customer_type || 'b2c').toLowerCase() === 'b2b' ? 'b2b' : 'b2c';
    return {
        id: String(item.id),
        customer_name: a.customer_name || '',
        customer_type: type,
        business_name: a.business_name || '',
        tin: a.tin || '',
        credit_terms_days: a.credit_terms_days ?? null,
        updated_at: a.updated_at || null,
        deleted_at: a.deleted_at || null,
    };
}

export async function ensureTabs() {
    const tabs = await db.carts.orderBy('created_at').toArray();
    if (tabs.length > 0) return tabs;
    const now = new Date().toISOString();
    const created = [];
    for (let number = 1; number <= 2; number += 1) {
        const tab = {
            id: `tab-${now}-${number}-${Math.floor(Math.random() * 1e6)}`,
            name: `Tab ${number}`,
            number,
            mode: 'B2C',
            items: [],
            held: false,
            held_at: null,
            created_at: now,
            updated_at: now,
        };
        await db.carts.put(tab);
        created.push(tab);
    }
    return created;
}
