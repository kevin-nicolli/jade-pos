import { db, ensureTabs } from './db.js';
import * as fmt from './format.js';
import * as pricing from './pricing.js';
import { cashCountCents, parseAmountToCents, SHIFT_DENOMINATIONS, varianceCents } from './shift.js';
import { createApi } from './api.js';
import { adjustLocalStockForSale, createSyncEngine } from './sync.js';
import * as backup from './backup.js';
import * as queue from './queue.js';
import { createScanner } from './scanner.js';
import { createSheetManager } from './ui/sheets.js';
import {
    createAudioFeedback,
    DEFAULT_PREFERENCES,
    loadPreferences,
    normalizePreferences,
    POS_PREFERENCES_KEY,
    savePreferences,
} from './preferences.js';

const config = JSON.parse(document.getElementById('pos-bootstrap')?.textContent || '{}');
const root = document.getElementById('pos-app');
const api = createApi(config);
const sheets = createSheetManager();
let preferences = loadPreferences();
const audio = createAudioFeedback({ getPreferences: () => preferences });
const WAKE_LOCK_PREF_KEY = 'jade_pos_wake_lock_pref';
const PAYMENT_METHOD_LABELS = { 'Store Credit': 'Utang' };
let wakeLockSentinel = null;

function loadWakeLockPreference() {
    try {
        return window.localStorage.getItem(WAKE_LOCK_PREF_KEY) === '1';
    } catch {
        return false;
    }
}

function saveWakeLockPreference(value) {
    try {
        window.localStorage.setItem(WAKE_LOCK_PREF_KEY, value ? '1' : '0');
    } catch {
        // Storage can be unavailable in private mode.
    }
}

const state = {
    products: [],
    customers: [],
    units: {},
    settings: null,
    currency: config.currency || { symbol: '₱', code: 'PHP', thousand_separator: ',', decimal_separator: '.' },
    tabs: [],
    activeTabId: null,
    sales: [],
    queue: [],
    sync: { online: navigator.onLine, syncing: false, queueCount: 0, needsReview: 0, lastError: null, status: 'synced' },
    scannerOpen: false,
    scannerStatus: '',
    itemDraft: null,
    miscDraft: null,
    checkout: {
        taxPercentage: 0,
        discountPercentage: 0,
        discountTemplate: null,
        beneficiaryName: '',
        beneficiaryId: '',
        beneficiaryError: null,
        paidStr: '',
        reviewing: false,
        splitMode: false,
        payments: [],
        activePaymentIndex: 0,
        customerId: null,
        customerName: '',
        customerQuery: '',
        customerPickerOpen: false,
        customerError: null,
    },
    checkoutGuardUntil: 0,
    receipt: null,
    shift: null,
    canVoidSales: Boolean(config.canVoidSales),
    receiptVoidReason: '',
    receiptVoidExpanded: false,
    receiptVoidError: null,
    importPreview: null,
    importError: null,
    storage: { usageMb: 0, quotaMb: 0, persisted: false },
    searchQuery: '',
    wakeLock: {
        supported: typeof navigator !== 'undefined' && 'wakeLock' in navigator,
        active: false,
        preferred: loadWakeLockPreference(),
    },
};

let toastTimer = null;
let toastToken = 0;
let saleSubmissionInFlight = false;
let lastLineDeletion = null;
let checkoutGuardTimer = null;
let activeHold = null;
let wedgeBuffer = '';
let wedgeTypedAt = 0;
let wedgeLastCode = '';
let wedgeLastCodeAt = 0;
let cartSwipe = null;
let suppressCartClickUntil = 0;
let resolveReady;
const readyPromise = new Promise((resolve) => {
    resolveReady = resolve;
});

const scanner = createScanner({
    cooldownMs: Number(config.defaults?.scan_cooldown_ms ?? 1500),
    onDetect: (code) => handleScanCode(code),
    onStatus: (message) => {
        state.scannerStatus = message;
        const hint = document.querySelector('[data-testid="scanner-hint"]');
        if (hint) hint.textContent = message;
    },
});

const sync = createSyncEngine({
    api,
    onChange: (next) => {
        state.sync = next;
        renderHeader();
        renderDock();
        if (sheets.getActiveName() === 'receipt' && state.receipt) refreshReceipt();
        if (sheets.getActiveName() === 'queue') refreshQueueSheet();
    },
});

async function fetchSessionPayload({ consume = false } = {}) {
    const url = new URL(config.sessionUrl || '/app/pos/session', window.location.origin);
    if (consume) url.searchParams.set('consume', '1');
    try {
        const response = await fetch(url.toString(), {
            method: 'GET',
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!response.ok) return null;
        return await response.json();
    } catch {
        return null;
    }
}

function closeScannerForSheet() {
    if (state.scannerOpen) {
        state.scannerOpen = false;
        scanner.stop();
        renderScanner();
        return;
    }
    scanner.stop();
}

function openSheet(options) {
    closeScannerForSheet();
    sheets.open(options);
}

function money(value) {
    return fmt.formatMoney(value, state.currency);
}

function productImageHtml(product, sizeClass = 'w-10 h-10') {
    const src = product?.image || '/images/fallback_product_image.png';
    return `<img src="${fmt.escapeHtml(src)}" alt="" loading="lazy" class="shrink-0 pos-thumb ${sizeClass} rounded-lg object-cover bg-stone-100 border border-slate-200" data-testid="product-thumb">`;
}

function productById(id) {
    return state.products.find((p) => String(p.id) === String(id)) || null;
}

function activeTab() {
    return state.tabs.find((t) => t.id === state.activeTabId)
        || state.tabs.find((t) => !t.held)
        || state.tabs[0]
        || null;
}

function defaultTaxRate() {
    return Math.round(Number(config.defaults?.tax_rate || 0));
}

function tabPricingMode(tab) {
    return String(tab?.mode || 'B2C').toLowerCase() === 'b2b' ? 'b2b' : 'b2c';
}

function resetCheckout() {
    state.checkout = {
        taxPercentage: defaultTaxRate(),
        discountPercentage: 0,
        discountTemplate: null,
        beneficiaryName: '',
        beneficiaryId: '',
        beneficiaryError: null,
        paidStr: '',
        reviewing: false,
        splitMode: false,
        payments: [],
        activePaymentIndex: 0,
        customerId: null,
        customerName: '',
        customerQuery: '',
        customerPickerOpen: false,
        customerError: null,
    };
}

function paymentMethodLabel(method) {
    return PAYMENT_METHOD_LABELS[method] || method || 'Cash';
}

function configuredPaymentMethods() {
    const configured = Array.isArray(config.defaults?.payment_methods)
        ? config.defaults.payment_methods.filter((m) => typeof m === 'string' && m)
        : [];
    const methods = configured.length > 0 ? [...configured] : ['Cash', 'GCash', 'Maya', 'GrabPay', 'Store Credit'];
    if (!methods.includes('Cash')) methods.unshift('Cash');
    const creditMethods = Array.isArray(config.defaults?.credit_methods) && config.defaults.credit_methods.length > 0
        ? config.defaults.credit_methods
        : ['Store Credit'];
    for (const credit of creditMethods) {
        if (!methods.includes(credit)) methods.push(credit);
    }
    return Array.from(new Set(methods));
}

function isCreditMethod(method) {
    const creditMethods = Array.isArray(config.defaults?.credit_methods) && config.defaults.credit_methods.length > 0
        ? config.defaults.credit_methods
        : ['Store Credit'];
    return creditMethods.includes(method);
}

async function refreshCustomersFromDb() {
    const rows = await db.customers.toArray();
    state.customers = rows
        .filter((customer) => !customer.deleted_at)
        .sort((a, b) => String(a.customer_name || '').localeCompare(String(b.customer_name || '')));
}

function toCents(value) {
    return Math.round((Number(value) || 0) * 100);
}

function fromCents(cents) {
    return fmt.round2((Number(cents) || 0) / 100);
}

function applyPreferencesToRoot() {
    if (!root) return;
    root.dataset.posTheme = preferences.theme;
    root.dataset.posDensity = preferences.density;
    root.dataset.posSubmitSafety = preferences.submitSafety;
    sheets.setScope({
        posTheme: preferences.theme,
        posDensity: preferences.density,
        posSubmitSafety: preferences.submitSafety,
    });
}

function updatePreferences(patch = {}) {
    preferences = normalizePreferences({ ...preferences, ...patch });
    savePreferences(preferences);
    applyPreferencesToRoot();
    if (sheets.getActiveName() === 'preferences') {
        sheets.update(preferencesSheetHtml());
    }
}

function haptic(pattern) {
    if (!preferences.hapticsEnabled) return;
    if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
        try {
            navigator.vibrate(pattern);
        } catch {
            // Vibration is optional.
        }
    }
}

function feedback(kind = 'item_added') {
    const played = audio.play(kind);
    if (kind === 'qty_incremented') haptic(12);
    else if (kind === 'error' || kind === 'blocked') haptic([35, 45, 35]);
    else haptic(18);
    return played;
}

function refreshWakeUi() {
    if (sheets.getActiveName() === 'preferences') {
        sheets.update(preferencesSheetHtml());
    }
}

async function requestWakeLock({ notify = false } = {}) {
    if (!('wakeLock' in navigator)) {
        state.wakeLock.supported = false;
        if (notify) showToast('Screen Wake Lock is not supported on this browser.', 'error');
        refreshWakeUi();
        return false;
    }
    if (wakeLockSentinel) {
        state.wakeLock.active = true;
        refreshWakeUi();
        return true;
    }
    try {
        wakeLockSentinel = await navigator.wakeLock.request('screen');
        state.wakeLock.active = true;
        state.wakeLock.supported = true;
        wakeLockSentinel.addEventListener('release', () => {
            wakeLockSentinel = null;
            state.wakeLock.active = false;
            refreshWakeUi();
        });
        refreshWakeUi();
        if (notify) showToast('Screen will stay awake.');
        return true;
    } catch (err) {
        wakeLockSentinel = null;
        state.wakeLock.active = false;
        refreshWakeUi();
        if (notify) showToast(`Could not keep screen awake: ${err?.message || 'not allowed'}`, 'error');
        return false;
    }
}

async function releaseWakeLock() {
    if (wakeLockSentinel) {
        try {
            await wakeLockSentinel.release();
        } catch {
            // Releasing an already released wake lock is safe.
        }
    }
    wakeLockSentinel = null;
    state.wakeLock.active = false;
    refreshWakeUi();
}

async function toggleWakeLock() {
    const next = !state.wakeLock.preferred;
    state.wakeLock.preferred = next;
    saveWakeLockPreference(next);
    if (next) {
        const ok = await requestWakeLock({ notify: true });
        if (!ok) {
            state.wakeLock.preferred = false;
            saveWakeLockPreference(false);
        }
    } else {
        await releaseWakeLock();
        showToast('Screen Wake Lock off.');
    }
    refreshWakeUi();
}

applyPreferencesToRoot();

function productUnitOptions(product) {
    if (product.units && product.units.length > 0) {
        return product.units.map((u) => ({ ...u }));
    }
    const info = pricing.resolveProductUnit(product, state.units);
    return [{
        unit_id: info.unit_id,
        short_name: info.unit_short_name,
        name: info.unit_name,
        conversion_factor: info.conversion_factor,
        allow_decimal: info.allow_decimal,
        b2c_price: info.b2c_price,
        b2b_price: info.b2b_price,
        b2b_min_qty: info.b2b_min_qty,
        is_default: true,
    }];
}

function defaultUnitOption(product) {
    const options = productUnitOptions(product);
    return options.find((u) => u.is_default)
        || options.find((u) => String(u.unit_id) === String(product.base_unit_id))
        || options.find((u) => u.short_name === product.unit)
        || options[0];
}

function lineUnitControlHtml(line) {
    const options = productUnitOptions(line.product);
    const currentUnitId = line.unitInfo.unit_id ?? line.unit_id;
    if (options.length <= 1) {
        return `<span class="inline-flex items-center rounded-md bg-stone-100 px-1.5 py-0.5 text-[10px] font-semibold text-stone-700 shrink-0" data-testid="line-unit">${fmt.escapeHtml(line.unitInfo.unit_short_name)}</span>`;
    }

    const selected = options.find((u) => String(u.unit_id) === String(currentUnitId))
        || options.find((u) => u.short_name === line.unitInfo.unit_short_name)
        || options[0];
    const base = options.find((u) => u.is_default)
        || options.find((u) => String(u.unit_id) === String(line.product.base_unit_id))
        || options.find((u) => u.short_name === line.product.unit)
        || options[0];
    const selectedInfo = pricing.resolveProductUnit(line.product, state.units, selected.unit_id, null);
    const conversionNote = (unitInfo) => {
        if (!base || unitInfo.is_base_unit || !(unitInfo.conversion_factor > 0)) return null;
        return `1 ${unitInfo.unit_short_name} = ${fmt.formatQty(unitInfo.conversion_factor)} ${base.short_name}`;
    };
    let note = null;
    if (!selectedInfo.is_base_unit) {
        note = conversionNote(selectedInfo);
    } else if (base) {
        const notes = options
            .map((u) => pricing.resolveProductUnit(line.product, state.units, u.unit_id, null))
            .filter((info) => !info.is_base_unit && info.conversion_factor > 0)
            .sort((a, b) => a.conversion_factor - b.conversion_factor || a.unit_short_name.localeCompare(b.unit_short_name))
            .map(conversionNote)
            .filter(Boolean);
        if (notes.length) note = notes.join(' · ');
    }
    const title = note || 'Change unit';
    const optionsHtml = options.map((u) => `<option value="${fmt.escapeHtml(u.unit_id)}" ${String(u.unit_id) === String(selected.unit_id) ? 'selected' : ''}>${fmt.escapeHtml(u.short_name)}</option>`).join('');
    const noteHtml = note ? `<span data-testid="line-unit-note" class="max-w-[76px] text-[9px] font-medium leading-tight text-stone-500">${fmt.escapeHtml(note)}</span>` : '';

    return `<div class="flex flex-col items-start gap-0.5 min-w-0"><select data-input="line-unit" data-line-id="${fmt.escapeHtml(line.lineId)}" data-testid="line-unit-select" aria-label="Unit for ${fmt.escapeHtml(line.product.name)}" title="${fmt.escapeHtml(title)}" class="pos-line-unit-select shrink-0">${optionsHtml}</select>${noteHtml}</div>`;
}

async function changeLineUnit(lineId, targetUnitId) {
    const tab = activeTab();
    if (!tab) return false;
    const items = [...(tab.items || [])];
    const idx = items.findIndex((i) => i.lineId === lineId);
    if (idx < 0) {
        renderAll();
        return false;
    }
    const item = { ...items[idx] };
    if (item.is_misc) {
        renderAll();
        return false;
    }
    const product = productById(item.product_id);
    if (!product) {
        renderAll();
        return false;
    }
    const options = productUnitOptions(product);
    const target = options.find((u) => String(u.unit_id) === String(targetUnitId));
    if (!target) {
        showToast('Selected unit is not available for this product.', 'error');
        renderAll();
        return false;
    }

    const oldInfo = pricing.resolveProductUnit(product, state.units, item.unit_id, item.unit_short_name);
    const newInfo = pricing.resolveProductUnit(product, state.units, target.unit_id, null);
    if (String(oldInfo.unit_id) === String(newInfo.unit_id)) {
        renderAll();
        return false;
    }

    const oldQuantity = Number(item.quantity || 0);
    let quantity;
    try {
        quantity = pricing.convertQuantity(oldQuantity, oldInfo, newInfo);
    } catch (err) {
        showToast(`Cannot switch to ${newInfo.unit_short_name || 'that unit'}: ${err.message}`, 'error');
        renderAll();
        return false;
    }

    const discountType = item.discount_type || 'fixed';
    let discount = Number(item.discount || 0);
    if (discountType !== 'percentage' && oldQuantity > 0 && quantity > 0) {
        discount = Math.round(((discount * oldQuantity) / quantity) * 10000) / 10000;
    }

    const nextItem = {
        ...item,
        unit_id: newInfo.unit_id,
        unit_short_name: newInfo.unit_short_name,
        quantity,
        discount,
        discount_type: discountType,
    };
    const previewItems = [...items];
    previewItems[idx] = nextItem;
    const previewTab = { ...tab, items: previewItems };
    const previewLines = getLines(previewTab);
    const stockIssues = computeStockIssues(
        previewLines,
        state.products,
        state.tabs.map((t) => (t.id === tab.id ? previewTab : t)),
        state.activeTabId || tab.id
    );
    if (stockIssues.length > 0) {
        showToast(`Not enough stock for ${stockIssues[0].product.name}.`, 'error');
        renderAll();
        return false;
    }

    const duplicate = previewItems.some((other, otherIdx) => {
        if (otherIdx === idx || other.is_misc || String(other.product_id) !== String(product.id)) return false;
        const otherInfo = pricing.resolveProductUnit(product, state.units, other.unit_id, other.unit_short_name);
        return String(otherInfo.unit_id) === String(newInfo.unit_id);
    });
    if (duplicate) {
        showToast('Product exists in the cart!', 'error');
        renderAll();
        return false;
    }

    items[idx] = nextItem;
    await saveTabItems(tab.id, items);
    renderAll();
    return true;
}

function getLines(tab) {
    if (!tab) return [];
    const lines = [];
    const mode = tabPricingMode(tab);
    for (const item of tab.items || []) {
        if (item.is_misc) {
            const amount = fmt.round2(item.amount ?? 0);
            const note = item.note || 'Open Price Item';
            const syntheticProduct = {
                id: item.lineId || item.product_id || 'misc',
                name: note,
                code: 'MISC',
                unit: '',
                image: '/images/fallback_product_image.png',
                is_misc: true,
            };
            const unitInfo = {
                unit_id: null,
                unit_short_name: '',
                unit_name: '',
                conversion_factor: 0,
                allow_decimal: false,
                is_base_unit: true,
                b2c_price: null,
                b2b_price: null,
                b2b_min_qty: null,
            };
            const calc = {
                price: amount,
                unit_price: amount,
                product_tax: 0,
                sub_total: amount,
                base_price: amount,
                product_discount: 0,
                product_discount_per_unit: 0,
                is_wholesale: false,
                wholesale_min_qty: null,
                wholesale_price: null,
                conversion_factor: 0,
                base_quantity: 0,
                allow_decimal: false,
                unit_id: null,
                unit_short_name: null,
            };
            lines.push({ ...item, is_misc: true, amount, note, product: syntheticProduct, unitInfo, calc });
            continue;
        }
        const product = productById(item.product_id);
        if (!product) continue;
        const unitInfo = pricing.resolveProductUnit(product, state.units, item.unit_id, item.unit_short_name);
        const calc = pricing.calculate(product, item.quantity, item.discount || 0, item.discount_type || 'fixed', unitInfo, null, mode);
        lines.push({ ...item, product, unitInfo, calc });
    }
    return lines;
}

function cartTotals(lines, { taxPercentage = 0, discountPercentage = 0, paid = null } = {}) {
    const subtotal = lines.reduce((sum, line) => sum + Number(line.calc.sub_total || 0), 0);
    return pricing.computeOrderTotals(subtotal, { taxPercentage, discountPercentage, shipping: 0, paid });
}

/**
 * Returns products in the active cart whose total base quantity exceeds local stock.
 * Base quantities cover multi-unit factors (e.g. 1 pack = 12 pc) and decimal kg.
 * Stock held in other open tabs is reserved so two tabs cannot sell the same stock.
 */
function computeStockIssues(lines, products, tabs, activeTabId) {
    const required = {};
    for (const line of lines) {
        if (line.is_misc || line.product_id === null || line.product_id === undefined) continue;
        const id = String(line.product_id);
        required[id] = (required[id] || 0) + Number(line.calc.base_quantity || 0);
    }

    const reserved = {};
    for (const tab of tabs) {
        if (tab.id === activeTabId) continue;
        for (const item of tab.items || []) {
            if (item.is_misc || item.product_id === null || item.product_id === undefined) continue;
            const product = products.find((p) => String(p.id) === String(item.product_id));
            if (!product || !(String(product.id) in required)) continue;
            const id = String(product.id);
            const unitInfo = pricing.resolveProductUnit(product, state.units, item.unit_id, item.unit_short_name);
            const calc = pricing.calculate(product, item.quantity, 0, 'fixed', unitInfo);
            reserved[id] = (reserved[id] || 0) + Number(calc.base_quantity || 0);
        }
    }

    const issues = [];
    for (const [id, need] of Object.entries(required)) {
        const product = products.find((p) => String(p.id) === id);
        if (!product) continue;
        const available = fmt.round3(Math.max(0, Number(product.quantity || 0) - (reserved[id] || 0)));
        if (need > available + 0.0001) {
            issues.push({ product, required: fmt.round3(need), available });
        }
    }
    return issues;
}

async function reloadLocal() {
    state.products = (await db.products.toArray()).sort((a, b) => a.name.localeCompare(b.name));
    await refreshCustomersFromDb();
    const units = await db.units.toArray();
    state.units = Object.fromEntries(units.map((u) => [String(u.id), u]));
    const settingsRows = await db.settings.toArray();
    state.settings = settingsRows[0] || null;
    if (state.settings?.currency) state.currency = state.settings.currency;
    state.tabs = await db.carts.orderBy('created_at').toArray();
    const usableTabs = state.tabs.filter((t) => !t.held);
    if (!usableTabs.some((t) => t.id === state.activeTabId)) {
        state.activeTabId = usableTabs[0]?.id || state.tabs[0]?.id || null;
    }
    state.sales = await db.sales.orderBy('created_at').reverse().toArray();
    state.queue = await db.sync_queue.orderBy('created_at').toArray();
}

async function saveTabItems(tabId, items) {
    await db.carts.update(tabId, { items, updated_at: new Date().toISOString() });
    await reloadLocal();
}

function showToast(message, type = 'success', { duration = 2600, actionLabel = null, action = null, testid = null, onExpire = null } = {}) {
    const el = document.getElementById('pos-toast');
    if (!el) return;
    if (toastTimer) window.clearTimeout(toastTimer);
    const token = ++toastToken;
    el.className = `pos-toast fixed top-14 left-1/2 -translate-x-1/2 z-[60] max-w-[92vw] rounded-xl px-4 py-2 text-sm font-semibold shadow-lg flex items-center gap-3 ${type === 'error' ? 'is-error' : ''} ${type === 'undo' ? 'is-undo' : ''}`;
    el.innerHTML = '';
    const text = document.createElement('span');
    text.textContent = message;
    el.appendChild(text);
    if (actionLabel && action) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.dataset.action = action;
        btn.dataset.testid = testid || 'toast-action';
        btn.className = 'pos-toast-action';
        btn.textContent = actionLabel;
        el.appendChild(btn);
    }
    el.classList.remove('hidden');
    toastTimer = window.setTimeout(() => {
        if (token !== toastToken) return;
        el.classList.add('hidden');
        el.innerHTML = '';
        if (onExpire) onExpire();
    }, duration);
}

function mountShell() {
    root.innerHTML = `
        <header id="pos-header" data-testid="pos-header" class="shrink-0 bg-white border-b border-slate-200 px-2 py-1 flex flex-col gap-1 sm:h-[52px] sm:flex-row sm:items-center sm:gap-2 sm:py-0"></header>
        <section id="scanner-strip" data-testid="scanner-strip" class="shrink-0"></section>
        <main id="cart-list" data-testid="cart-list" class="pos-cart-list flex-1 overflow-y-auto overscroll-contain px-3 py-2"></main>
        <footer id="pos-dock" data-testid="pos-dock" class="shrink-0 bg-white border-t border-slate-200 px-3 pt-2 pb-safe space-y-2"></footer>
        <div id="pos-toast" data-testid="scanner-toast" role="status" aria-live="polite" class="hidden fixed top-14 left-1/2 -translate-x-1/2 z-[60] max-w-[92vw] rounded-xl px-4 py-2 text-sm font-semibold text-white shadow-lg"></div>
        <div id="update-banner" data-testid="update-banner" class="hidden fixed top-0 inset-x-0 z-[70] bg-amber-400 text-stone-900 px-3 py-2 text-sm font-semibold items-center justify-between gap-2 shadow"></div>
    `;
}

function posLogoSrc(url) {
    const value = String(url || '').trim();
    if (!value) return '';
    try {
        const parsed = new URL(value, window.location.origin);
        if (parsed.pathname.startsWith('/storage/')) return parsed.pathname;
        return value;
    } catch {
        return value;
    }
}

function renderHeader() {
    const el = document.getElementById('pos-header');
    if (!el) return;

    const visibleTabs = state.tabs.filter((tab) => !tab.held);
    const heldCarts = state.tabs.filter((tab) => tab.held && (tab.items || []).length > 0);

    const tabsHtml = visibleTabs.map((tab) => {
        const active = tab.id === state.activeTabId;
        const count = (tab.items || []).length;
        const slug = String(tab.name || 'tab').toLowerCase().replace(/[^a-z0-9]+/g, '-');
        return `<button type="button" data-action="tab-select" data-tab-id="${fmt.escapeHtml(tab.id)}" data-testid="tab-${fmt.escapeHtml(slug)}" class="pos-pill shrink-0 px-3 text-xs ${active ? 'pos-pill-active' : 'pos-pill-idle'}">${fmt.escapeHtml(tab.name)}${count ? `<span class="ml-1 rounded-full bg-black/10 px-1.5 text-[10px] tabular-nums">${count}</span>` : ''}</button>`;
    }).join('');

    const mode = activeTab()?.mode || 'B2C';
    const status = state.sync.status;
    const badge = sync.badgeText();
    const badgeClass = status === 'offline'
        ? 'bg-amber-100 text-amber-800 border-amber-200'
        : status === 'issue'
            ? 'bg-red-100 text-red-700 border-red-200'
            : status === 'syncing'
                ? 'bg-sky-100 text-sky-700 border-sky-200'
                : 'bg-emerald-50 text-emerald-700 border-emerald-200';
    const dotClass = status === 'offline'
        ? 'bg-amber-500'
        : status === 'issue'
            ? 'bg-red-500'
            : status === 'syncing'
                ? 'bg-sky-500'
                : 'bg-emerald-500';
    const heldBadgeHtml = heldCarts.length > 0
        ? `<button type="button" data-action="resume-held" data-testid="held-badge" class="pos-btn-secondary w-12 h-12 px-0 text-xs shrink-0 relative" aria-label="Resume latest held cart (${heldCarts.length} held)" title="Tap to resume latest held cart"><span aria-hidden="true">📌</span><span class="tabular-nums">${heldCarts.length}</span></button>`
        : '';

    const companyLogo = posLogoSrc(state.settings?.company_logo || config.settings?.company_logo || '');
    const companyName = state.settings?.company_name || config.settings?.company_name || 'Jade POS';
    const brandHtml = `
        <div class="shrink-0 flex items-center gap-2 sm:gap-2.5" data-testid="pos-brand">
            <span class="relative grid h-9 w-9 shrink-0 place-items-center overflow-hidden rounded-lg border border-slate-200 bg-white" data-testid="pos-brand-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5 text-emerald-700" aria-hidden="true"><path d="M3.75 9 5.25 4.5h13.5L20.25 9M3.75 9h16.5M3.75 9a2.25 2.25 0 0 0 4.5 0 2.25 2.25 0 0 0 4.5 0 2.25 2.25 0 0 0 4.5 0 2.25 2.25 0 0 0 4.5 0M5.25 11.25V20.25h13.5v-9M9.75 20.25v-5.25h4.5v5.25" /></svg>
                ${companyLogo ? `<img src="${fmt.escapeHtml(companyLogo)}" alt="${fmt.escapeHtml(companyName)} logo" data-testid="pos-brand-logo" class="absolute inset-0 h-full w-full bg-white object-contain p-0.5" onerror="this.style.display='none'" />` : ''}
            </span>
            <span class="hidden md:block max-w-[150px] truncate text-xs font-bold text-stone-900" data-testid="pos-brand-name">${fmt.escapeHtml(companyName)}</span>
        </div>`;

    el.innerHTML = `
        ${brandHtml}
        <div class="w-full sm:flex-1 sm:min-w-0 overflow-x-auto no-scrollbar flex items-center gap-2" data-testid="tab-strip">
            ${tabsHtml}
            <button type="button" data-action="tab-add" data-testid="tab-add" class="pos-pill shrink-0 w-12 px-0 text-lg pos-pill-idle" aria-label="New tab">+</button>
        </div>
        <div class="w-full sm:w-auto sm:contents flex items-center justify-between gap-2">
            <div class="shrink-0 flex items-center gap-2" data-testid="mode-toggle">
                ${(state.settings?.enable_b2b === false || config.settings?.enable_b2b === false ? ['B2C'] : ['B2C', 'B2B']).map((m) => `<button type="button" data-action="mode-set" data-mode="${m}" data-testid="mode-${m}" class="pos-pill w-12 px-0 text-[11px] ${mode === m ? 'pos-pill-active' : 'pos-pill-idle'}">${m}</button>`).join('')}
            </div>
            <div class="flex-1 min-w-0 flex items-center justify-end gap-2">
                <button type="button" data-action="open-queue" data-testid="sync-badge" data-status="${status}" class="min-w-0 h-12 min-h-[48px] px-2.5 rounded-full border flex items-center gap-1.5 text-[10px] font-semibold whitespace-nowrap ${badgeClass}" aria-label="Open sync queue" title="Sync status. Tap to open queue.">
                    <span class="h-2 w-2 rounded-full shrink-0 ${dotClass}"></span><span class="truncate">${fmt.escapeHtml(badge)}</span>
                </button>
                ${heldBadgeHtml}
                <button type="button" data-action="open-preferences" data-testid="open-preferences" class="pos-btn-secondary w-12 h-12 px-0 text-lg shrink-0" aria-label="POS preferences" title="POS preferences">⚙</button>
            </div>
        </div>
    `;

    el.querySelector('[data-action="tab-select"].pos-pill-active')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}

function renderScanner() {
    const el = document.getElementById('scanner-strip');
    if (!el) return;
    if (!state.scannerOpen) {
        el.innerHTML = '';
        return;
    }
    el.innerHTML = `
        <div class="bg-stone-100 border-b border-slate-200 px-3 py-2 space-y-2" data-testid="scanner-panel">
            <div class="relative rounded-xl overflow-hidden bg-black h-36">
                <video id="scanner-video" class="h-full w-full object-cover" muted playsinline></video>
                <div class="absolute inset-0 flex items-center justify-center px-3 text-center text-xs text-white/85 pointer-events-none" data-testid="scanner-hint" role="status" aria-live="polite">${fmt.escapeHtml(state.scannerStatus || 'Starting camera…')}</div>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" data-action="scanner-face" data-testid="scanner-face" class="pos-btn-secondary flex-1 text-xs">Switch camera</button>
                <button type="button" data-action="scanner-close" data-testid="scanner-close" class="pos-btn-secondary flex-1 text-xs">Close scanner</button>
            </div>
            <form data-action="scanner-manual-form" data-testid="scanner-manual-form" class="flex items-center gap-2">
                <input type="text" data-input="scanner-manual" data-testid="scanner-manual-input" class="pos-input flex-1 min-w-0" placeholder="Enter barcode or code" autocomplete="off" autocapitalize="characters" enterkeyhint="done">
                <button type="submit" data-testid="scanner-manual-submit" class="pos-btn-primary px-4 text-sm">Add</button>
            </form>
        </div>
    `;
}

async function startScannerPreview() {
    const video = document.getElementById('scanner-video');
    if (!video) return;
    state.scannerStatus = 'Starting camera…';
    const hint = document.querySelector('[data-testid="scanner-hint"]');
    if (hint) hint.textContent = state.scannerStatus;
    await scanner.start(video);
}

function renderCart() {
    const el = document.getElementById('cart-list');
    if (!el) return;
    const lines = getLines(activeTab());

    if (lines.length === 0) {
        el.innerHTML = `
            <div class="flex-1 flex flex-col items-center justify-center text-center text-stone-500 gap-2 py-10" data-testid="cart-empty">
                <div class="text-4xl" aria-hidden="true">🛒</div>
                <div class="text-sm font-medium">Cart is empty</div>
                <div class="text-xs">Tap Search / Numpad, or open the scanner.</div>
            </div>
        `;
    } else {
        const toolbar = `
            <div class="flex items-center justify-between gap-2 px-1 shrink-0" data-testid="cart-toolbar">
                <span class="text-xs font-semibold text-stone-500 tabular-nums">${lines.length} item${lines.length === 1 ? '' : 's'}</span>
                <div class="flex items-center gap-1.5">
                    <button type="button" data-action="park-cart" data-testid="park-cart" class="pos-btn-secondary h-12 px-3 text-xs" aria-label="Park cart on this device"><span data-testid="hold-cart" class="contents">Park</span></button>
                    <button type="button" data-action="clear-cart" data-hold-confirm="800" data-testid="clear-cart" class="pos-btn-secondary pos-hold-btn h-12 px-3 text-xs text-red-600" aria-label="Hold for 0.8 seconds to clear cart">Hold to Clear</button>
                </div>
            </div>
        `;
        el.innerHTML = toolbar + lines.map((line) => {
            if (line.is_misc) {
                return `
                    <div class="pos-card pos-cart-row flex items-center" data-testid="cart-line" data-is-misc="1" data-line-id="${fmt.escapeHtml(line.lineId)}" data-product-id="">
                        <button type="button" data-action="line-edit" data-line-id="${fmt.escapeHtml(line.lineId)}" class="pos-line-edit flex-1 min-w-0 text-left flex items-center gap-2" data-testid="line-edit">
                            <div class="w-10 h-10 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center text-lg shrink-0" aria-hidden="true">🏷</div>
                            <div class="min-w-0 flex-1 overflow-hidden">
                                <div class="font-semibold truncate pos-line-name">${fmt.escapeHtml(line.note)}</div>
                                <div class="mt-0.5 flex items-center gap-1.5 pos-line-meta text-stone-500 min-w-0 overflow-hidden">
                                    <span class="inline-flex items-center rounded-md bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-800 shrink-0" data-testid="line-misc-badge">Open Price</span>
                                    <span class="truncate">No stock deduction</span>
                                </div>
                                <div class="font-bold tabular-nums text-stone-900 pos-line-total" data-testid="line-total">${money(line.amount)}</div>
                            </div>
                        </button>
                        <div class="shrink-0 flex items-center gap-1.5">
                            <button type="button" data-action="line-delete" data-line-id="${fmt.escapeHtml(line.lineId)}" data-testid="line-delete" class="pos-btn-secondary w-12 px-0 text-base text-red-600" aria-label="Remove ${fmt.escapeHtml(line.note)}">✕</button>
                        </div>
                    </div>
                `;
            }
            const qty = fmt.formatQty(line.quantity);
            return `
                <div class="pos-card pos-cart-row flex items-center" data-testid="cart-line" data-line-id="${fmt.escapeHtml(line.lineId)}" data-product-id="${fmt.escapeHtml(line.product.id)}">
                    <div role="button" tabindex="0" data-action="line-edit" data-line-id="${fmt.escapeHtml(line.lineId)}" class="pos-line-edit flex-1 min-w-0 text-left flex items-center gap-2" data-testid="line-edit">
                        ${productImageHtml(line.product)}
                        <div class="min-w-0 flex-1 overflow-hidden">
                            <div class="font-semibold truncate pos-line-name">${fmt.escapeHtml(line.product.name)}</div>
                            <div class="mt-0.5 flex items-center gap-1.5 pos-line-meta text-stone-500 tabular-nums min-w-0 overflow-hidden">
                                ${lineUnitControlHtml(line)}
                                <span class="truncate">${qty} × ${money(line.calc.price)}</span>
                            </div>
                            <div class="font-bold tabular-nums text-stone-900 pos-line-total" data-testid="line-total">${money(line.calc.sub_total)}</div>
                        </div>
                    </div>
                    <div class="shrink-0 flex items-center gap-1.5">
                        <button type="button" data-action="line-dec" data-line-id="${fmt.escapeHtml(line.lineId)}" data-testid="line-dec" class="pos-btn-secondary w-12 px-0 text-xl" aria-label="Decrease quantity">−</button>
                        <span class="w-5 text-center text-sm font-semibold tabular-nums" data-testid="line-qty">${qty}</span>
                        <button type="button" data-action="line-inc" data-line-id="${fmt.escapeHtml(line.lineId)}" data-testid="line-inc" class="pos-btn-secondary w-12 px-0 text-xl" aria-label="Increase quantity">+</button>
                        <button type="button" data-action="line-delete" data-line-id="${fmt.escapeHtml(line.lineId)}" data-testid="line-delete" class="pos-btn-secondary w-12 px-0 text-base text-red-600" aria-label="Remove ${fmt.escapeHtml(line.product.name)}">✕</button>
                    </div>
                </div>
            `;
        }).join('');
    }

    renderDock();
}

function renderDock() {
    const el = document.getElementById('pos-dock');
    if (!el) return;
    const lines = getLines(activeTab());
    const totals = cartTotals(lines);
    const queueCount = state.sync.queueCount || 0;

    el.innerHTML = `
        <div class="flex items-center gap-2">
            <button type="button" data-action="open-search" data-testid="open-search" class="pos-btn-secondary flex-1 min-w-0 px-3 text-sm justify-start gap-2">
                <span aria-hidden="true">🔍</span><span class="truncate">Search / Numpad</span>
            </button>
            <button type="button" data-action="scanner-toggle" data-testid="scanner-toggle" class="pos-btn-secondary w-12 px-0 text-lg" aria-label="Scanner">▣</button>
            <button type="button" data-action="open-misc" data-testid="open-misc" class="pos-btn-secondary w-12 px-0 text-lg" aria-label="Open price or misc item" title="Open price / misc item">🏷</button>
            <button type="button" data-action="open-shift" data-testid="open-shift" class="pos-btn-secondary w-12 px-0 text-lg" aria-label="Shift cash count and readings" title="Shift / Cash count">💵</button>
            <button type="button" data-action="open-backup" data-testid="open-backup" class="pos-btn-secondary w-12 px-0 text-lg" aria-label="Backup and data">⇅</button>
            <button type="button" data-action="open-queue" data-testid="open-queue" class="pos-btn-secondary w-12 px-0 text-lg relative" aria-label="Sync queue">☁${queueCount ? `<span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] rounded-full bg-amber-500 text-white text-[10px] font-bold flex items-center justify-center px-1 tabular-nums" data-testid="queue-count">${queueCount}</span>` : ''}</button>
        </div>
        <button type="button" data-action="open-checkout" data-testid="open-checkout" class="pos-btn-primary w-full h-14 text-base tabular-nums" ${lines.length ? '' : 'disabled'}>
            Charge ${money(totals.total)}
        </button>
    `;
}

function renderAll() {
    renderHeader();
    renderCart();
}

/* ------------------------------------------------------------------ */
/* Item Unit & kg sheet                                                */
/* ------------------------------------------------------------------ */

function openItemSheet({ productId, lineId = null, unitId = null }) {
    const product = productById(productId);
    if (!product) return;
    const tab = activeTab();
    const line = lineId ? (tab?.items || []).find((i) => i.lineId === lineId) : null;
    const options = productUnitOptions(product);
    const selected = line
        ? options.find((u) => String(u.unit_id) === String(line.unit_id)) || defaultUnitOption(product)
        : (unitId !== null ? options.find((u) => String(u.unit_id) === String(unitId)) : null) || defaultUnitOption(product);

    state.itemDraft = {
        productId: product.id,
        lineId: line ? line.lineId : null,
        unitId: selected.unit_id,
        quantityStr: line ? String(line.quantity) : '1',
        discountStr: line ? String(line.discount || 0) : '0',
        discountType: line ? (line.discount_type || 'fixed') : 'fixed',
        error: null,
    };

    openSheet({ name: 'item', html: itemSheetHtml() });
}

function keypadHtml(target, allowDecimal) {
    const keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '.', '0', 'backspace'];
    return keys.map((key) => {
        const label = key === 'backspace' ? '⌫' : key;
        const disabled = key === '.' && !allowDecimal ? 'disabled' : '';
        return `<button type="button" data-action="keypad" data-target="${target}" data-key="${key}" data-testid="keypad-${target}-${key === 'backspace' ? 'backspace' : key}" class="pos-key" ${disabled}>${label}</button>`;
    }).join('');
}

function itemSheetHtml() {
    const draft = state.itemDraft;
    if (!draft) return '';
    const product = productById(draft.productId);
    if (!product) return '';
    const options = productUnitOptions(product);
    const unitInfo = pricing.resolveProductUnit(product, state.units, draft.unitId, null);
    const qty = parseFloat(draft.quantityStr) || 0;
    const discount = Math.max(0, parseFloat(draft.discountStr) || 0);
    const mode = tabPricingMode(activeTab());
    const calc = pricing.calculate(product, qty, discount, draft.discountType, unitInfo, null, mode);

    const unitPills = options.map((u) => {
        const active = String(u.unit_id) === String(draft.unitId);
        const info = pricing.resolveProductUnit(product, state.units, u.unit_id, null);
        const price = pricing.calculate(product, 1, 0, 'fixed', info, null, mode).price;
        return `<button type="button" data-action="unit-select" data-unit-id="${fmt.escapeHtml(u.unit_id)}" data-testid="unit-pill-${fmt.escapeHtml(u.short_name)}" class="pos-pill shrink-0 px-3 py-1 text-xs flex-col gap-0 ${active ? 'pos-pill-active' : 'pos-pill-idle'}">
            <span>${fmt.escapeHtml(u.short_name)}</span><span class="text-[10px] font-normal tabular-nums opacity-80">${money(price)}</span>
        </button>`;
    }).join('');

    return `
        <div class="flex items-start justify-between gap-2 mb-3">
            <div class="min-w-0 flex items-center gap-2">
                ${productImageHtml(product, 'w-12 h-12')}
                <div class="min-w-0">
                    <div class="text-base font-bold truncate" data-testid="item-sheet-title">${fmt.escapeHtml(product.name)}</div>
                    <div class="text-xs text-stone-500 tabular-nums">${fmt.escapeHtml(product.code)} · Stock ${fmt.formatQty(product.quantity)} ${fmt.escapeHtml(product.unit)}</div>
                </div>
            </div>
            <button type="button" data-action="sheet-close" data-testid="sheet-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>
        <div class="flex gap-2 overflow-x-auto no-scrollbar pb-1" data-testid="unit-pills">${unitPills}</div>
        <div class="mt-3 grid grid-cols-2 gap-2">
            <div class="rounded-xl bg-stone-100 p-3">
                <div class="text-[11px] uppercase tracking-wide text-stone-500">Quantity (${fmt.escapeHtml(unitInfo.unit_short_name)})</div>
                <div class="text-2xl font-bold tabular-nums" data-testid="item-qty-display">${fmt.escapeHtml(draft.quantityStr || '0')}</div>
            </div>
            <div class="rounded-xl bg-emerald-50 border border-emerald-100 p-3">
                <div class="text-[11px] uppercase tracking-wide text-emerald-700">Subtotal</div>
                <div class="text-2xl font-bold tabular-nums text-emerald-700" data-testid="item-subtotal">${money(calc.sub_total)}</div>
                <div class="text-[11px] text-emerald-700/80 tabular-nums" data-testid="item-unit-price">${money(calc.price)} / ${fmt.escapeHtml(unitInfo.unit_short_name)}</div>
            </div>
        </div>
        <div class="mt-3 flex items-center gap-2">
            <label class="text-xs font-semibold text-stone-600 shrink-0" for="item-discount">Discount</label>
            <input id="item-discount" type="text" inputmode="decimal" data-input="item-discount" data-testid="item-discount" value="${fmt.escapeHtml(draft.discountStr)}" class="pos-input flex-1 min-w-0 text-right tabular-nums">
            <div class="flex gap-2 shrink-0">
                <button type="button" data-action="discount-type" data-type="fixed" data-testid="discount-type-fixed" class="pos-pill px-3 text-xs ${draft.discountType === 'fixed' ? 'pos-pill-active' : 'pos-pill-idle'}">₱</button>
                <button type="button" data-action="discount-type" data-type="percentage" data-testid="discount-type-percentage" class="pos-pill px-3 text-xs ${draft.discountType === 'percentage' ? 'pos-pill-active' : 'pos-pill-idle'}">%</button>
            </div>
        </div>
        ${draft.error ? `<div class="mt-2 text-xs font-semibold text-red-600" data-testid="item-error">${fmt.escapeHtml(draft.error)}</div>` : ''}
        <div class="mt-3 grid grid-cols-3 gap-2" data-testid="item-keypad">${keypadHtml('item', unitInfo.allow_decimal)}</div>
        <button type="button" data-action="item-update" data-testid="item-update" class="pos-btn-primary w-full h-14 mt-3 text-base">Update Item</button>
    `;
}

function updateItemLive() {
    const draft = state.itemDraft;
    if (!draft) return;
    const product = productById(draft.productId);
    if (!product) return;
    const unitInfo = pricing.resolveProductUnit(product, state.units, draft.unitId, null);
    const qty = parseFloat(draft.quantityStr) || 0;
    const discount = Math.max(0, parseFloat(draft.discountStr) || 0);
    const calc = pricing.calculate(product, qty, discount, draft.discountType, unitInfo, null, tabPricingMode(activeTab()));
    const subtotalEl = document.querySelector('[data-testid="item-subtotal"]');
    const priceEl = document.querySelector('[data-testid="item-unit-price"]');
    if (subtotalEl) subtotalEl.textContent = money(calc.sub_total);
    if (priceEl) priceEl.textContent = `${money(calc.price)} / ${unitInfo.unit_short_name}`;
}

async function updateItemFromDraft() {
    const draft = state.itemDraft;
    if (!draft) return;
    const product = productById(draft.productId);
    if (!product) return;
    const unitInfo = pricing.resolveProductUnit(product, state.units, draft.unitId, null);

    let qty;
    try {
        qty = pricing.normalizeQuantity(parseFloat(draft.quantityStr || '0'), unitInfo);
    } catch (err) {
        draft.error = err.message;
        sheets.update(itemSheetHtml());
        return;
    }

    const parsedDiscount = parseFloat(draft.discountStr || '0');
    const discount = Math.max(0, Number.isFinite(parsedDiscount) ? parsedDiscount : 0);
    if (draft.discountType === 'percentage' && discount > 100) {
        draft.error = 'Percentage discount must be between 0 and 100.';
        sheets.update(itemSheetHtml());
        return;
    }
    const tab = activeTab();
    if (!tab) return;
    const items = [...(tab.items || [])];
    const lineData = {
        lineId: draft.lineId || fmt.uuid(),
        product_id: product.id,
        unit_id: unitInfo.unit_id,
        unit_short_name: unitInfo.unit_short_name,
        quantity: qty,
        discount,
        discount_type: draft.discountType,
    };

    let previousItem = null;
    if (draft.lineId) {
        const idx = items.findIndex((i) => i.lineId === draft.lineId);
        if (idx >= 0) {
            previousItem = items[idx];
            items[idx] = lineData;
        } else {
            items.push(lineData);
        }
    } else {
        items.push(lineData);
    }

    await saveTabItems(tab.id, items);
    sheets.close();
    state.itemDraft = null;
    renderAll();
    if (previousItem && qty > Number(previousItem.quantity || 0)) feedback('qty_incremented');
    else feedback('item_added');
}

function nextTabNumber() {
    return state.tabs.reduce((max, tab) => Math.max(max, Number(tab.number || 0)), 0) + 1;
}

function makeEmptyTab(number, mode = 'B2C') {
    const now = new Date().toISOString();
    return {
        id: `tab-${fmt.uuid()}`,
        name: `Tab ${number}`,
        number,
        mode,
        items: [],
        held: false,
        held_at: null,
        created_at: now,
        updated_at: now,
    };
}

async function pruneExtraEmptyTabs(keepActiveId = null) {
    const tabs = await db.carts.orderBy('created_at').toArray();
    const visible = tabs.filter((tab) => !tab.held);
    let excess = visible.length - 2;
    if (excess <= 0) return;

    const removeIds = [];
    for (let i = visible.length - 1; i >= 0 && excess > 0; i -= 1) {
        const tab = visible[i];
        if ((tab.items || []).length > 0) continue;
        if (keepActiveId && tab.id === keepActiveId) continue;
        removeIds.push(tab.id);
        excess -= 1;
    }
    if (removeIds.length > 0) {
        await db.carts.bulkDelete(removeIds);
    }
}

async function ensureTabBuffer({ min = 2, mode = null } = {}) {
    const tabs = await db.carts.orderBy('created_at').toArray();
    let maxNumber = tabs.reduce((max, tab) => Math.max(max, Number(tab.number || 0)), 0);
    let visible = tabs.filter((tab) => !tab.held);

    while (visible.length < min) {
        maxNumber += 1;
        const newTab = makeEmptyTab(maxNumber, mode || activeTab()?.mode || 'B2C');
        await db.carts.put(newTab);
        visible.push(newTab);
    }

    await pruneExtraEmptyTabs(state.activeTabId);

    return visible.find((tab) => !(tab.items || []).length) || null;
}

function pricingSnapshotFor(tab) {
    return Object.fromEntries(getLines(tab).map((line) => [line.lineId, {
        price: line.calc.price,
        sub_total: line.calc.sub_total,
    }]));
}

async function parkActiveCart() {
    const tab = activeTab();
    if (!tab || tab.held) return;
    if (!(tab.items || []).length) {
        showToast('Cart is empty.', 'error');
        return;
    }
    const now = new Date().toISOString();
    const pricingSnapshot = pricingSnapshotFor(tab);
    await db.carts.update(tab.id, {
        held: true,
        held_at: now,
        pricing_snapshot: pricingSnapshot,
        updated_at: now,
    });
    const nextTab = await ensureTabBuffer({ min: 2, mode: tab.mode || 'B2C' });
    state.activeTabId = nextTab?.id || null;
    resetCheckout();
    if (sheets.getActiveName() === 'checkout') sheets.close();
    if (sheets.getActiveName() === 'misc') {
        sheets.close();
        state.miscDraft = null;
    }
    await reloadLocal();
    if (nextTab?.id) state.activeTabId = nextTab.id;
    renderAll();
    const heldCount = state.tabs.filter((t) => t.held && (t.items || []).length > 0).length;
    showToast(`Cart held · ${heldCount} held`);
}

async function resumeLatestHeldCart() {
    const held = state.tabs
        .filter((tab) => tab.held && (tab.items || []).length > 0)
        .sort((a, b) => String(b.held_at || '').localeCompare(String(a.held_at || '')));
    if (!held.length) {
        showToast('No held carts.', 'error');
        return;
    }
    const target = held[0];
    const pricingSnapshot = target.pricing_snapshot || null;
    const current = activeTab();
    const now = new Date().toISOString();
    const currentSnapshot = current && current.id !== target.id && !current.held && (current.items || []).length
        ? pricingSnapshotFor(current)
        : null;
    await db.transaction('rw', db.carts, async () => {
        if (current && current.id !== target.id && !current.held && (current.items || []).length) {
            await db.carts.update(current.id, {
                held: true,
                held_at: now,
                pricing_snapshot: currentSnapshot,
                updated_at: now,
            });
        }
        await db.carts.update(target.id, {
            held: false,
            held_at: null,
            pricing_snapshot: null,
            updated_at: now,
        });
    });
    state.activeTabId = target.id;
    await pruneExtraEmptyTabs(target.id);
    resetCheckout();
    if (sheets.getActiveName() === 'checkout') sheets.close();
    await reloadLocal();
    state.activeTabId = target.id;
    renderAll();
    const resumedTab = state.tabs.find((tab) => tab.id === target.id);
    const repriceWarning = Boolean(pricingSnapshot) && getLines(resumedTab).some((line) => {
        const snapshot = pricingSnapshot[line.lineId];
        if (!snapshot) return false;
        return Math.abs(Number(line.calc.price) - Number(snapshot.price)) > 0.009
            || Math.abs(Number(line.calc.sub_total) - Number(snapshot.sub_total)) > 0.009;
    });
    if (repriceWarning) {
        showToast(`Resumed ${target.name}. Prices changed while held; cart re-priced.`, 'undo', { duration: 4200 });
    } else {
        showToast(`Resumed ${target.name}.`);
    }
}

async function importResumedSale(payload) {
    if (!payload || !Array.isArray(payload.items) || payload.items.length === 0) return null;
    const token = String(payload.resume_token || payload.id || '');
    if (token) {
        const previous = await db.meta.get('last_resumed_token');
        if (previous?.value === token) return null;
    }
    const now = new Date().toISOString();
    const existingTabs = await db.carts.orderBy('created_at').toArray();
    const emptyTab = existingTabs.find((t) => !t.held && !(t.items || []).length);
    const number = emptyTab ? Number(emptyTab.number || nextTabNumber()) : nextTabNumber();
    const mode = String(payload.sale_channel || '').toLowerCase() === 'b2b' || String(payload.mode || '').toUpperCase() === 'B2B' ? 'B2B' : 'B2C';
    const tab = {
        id: emptyTab?.id || `tab-${fmt.uuid()}`,
        name: payload.reference ? `Held ${payload.reference}` : (emptyTab?.name || `Tab ${number}`),
        number,
        mode,
        created_at: emptyTab?.created_at || now,
        items: payload.items.map((item) => ({
            lineId: item.lineId || `held-${fmt.uuid()}`,
            is_misc: Boolean(item.is_misc),
            product_id: item.is_misc ? null : item.product_id,
            unit_id: item.unit_id ?? null,
            unit_short_name: item.unit_short_name ?? null,
            quantity: Number(item.quantity ?? 1),
            discount: Number(item.discount ?? 0),
            discount_type: item.discount_type || 'fixed',
            note: item.note || '',
            amount: Number(item.amount ?? 0),
            expected_subtotal: item.expected_subtotal ?? null,
        })),
        held: false,
        held_at: null,
        updated_at: now,
        resumed_from_sale_id: payload.id ?? null,
    };
    await db.carts.put(tab);
    await ensureTabBuffer({ min: 2, mode });
    if (token) await db.meta.put({ key: 'last_resumed_token', value: token });
    let repriceWarning = Boolean(payload.reprice_warning);
    if (!repriceWarning) {
        repriceWarning = getLines(tab).some((line) => !line.is_misc
            && line.expected_subtotal !== null
            && line.expected_subtotal !== undefined
            && Math.abs(Number(line.calc.sub_total) - Number(line.expected_subtotal)) > 0.009);
    }
    return { tabId: tab.id, name: tab.name, repriceWarning };
}

function openMiscSheet({ lineId = null } = {}) {
    const tab = activeTab();
    if (!tab) return;
    const line = lineId ? (tab.items || []).find((item) => item.lineId === lineId && item.is_misc) : null;
    state.miscDraft = {
        lineId: line ? line.lineId : null,
        amountStr: line ? fmt.round2(line.amount).toFixed(2) : '',
        note: line ? (line.note || '') : '',
        error: null,
    };
    openSheet({ name: 'misc', html: miscSheetHtml() });
}

function miscSheetHtml() {
    const draft = state.miscDraft;
    if (!draft) return '';
    const preview = Math.max(0, parseFloat(String(draft.amountStr || '').replace(/,/g, '')) || 0);
    return `
        <div class="flex items-center justify-between gap-2 mb-2">
            <div class="min-w-0">
                <div class="text-base font-bold">Open Price / Misc Item</div>
                <div class="text-[11px] text-stone-500">No stock deduction. Flagged for back-office review.</div>
            </div>
            <button type="button" data-action="sheet-close" data-testid="sheet-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>
        <div class="space-y-2">
            <div>
                <label for="misc-amount" class="text-xs font-semibold text-stone-600">Amount (${fmt.escapeHtml(state.currency.symbol || '₱')})</label>
                <input id="misc-amount" type="text" inputmode="decimal" data-input="misc-amount" data-testid="misc-amount" value="${fmt.escapeHtml(draft.amountStr)}" class="pos-input mt-1 text-right text-lg font-bold tabular-nums" placeholder="0.00" autocomplete="off" enterkeyhint="next">
                ${preview > 0 ? `<div class="mt-1 text-[11px] text-stone-500 tabular-nums" data-testid="misc-amount-preview">Line total ${money(fmt.round2(preview))}</div>` : ''}
            </div>
            <div>
                <label for="misc-note" class="text-xs font-semibold text-stone-600">Note / description</label>
                <input id="misc-note" type="text" data-input="misc-note" data-testid="misc-note" value="${fmt.escapeHtml(draft.note)}" maxlength="255" class="pos-input mt-1" placeholder="e.g. Repack / loose item / service" autocomplete="off" enterkeyhint="done">
            </div>
            ${draft.error ? `<div class="text-xs font-semibold text-red-600" data-testid="misc-error">${fmt.escapeHtml(draft.error)}</div>` : ''}
        </div>
        <button type="button" data-action="misc-save" data-testid="misc-save" class="pos-btn-primary w-full h-14 mt-3 text-base">${draft.lineId ? 'Update Open Price Item' : 'Add Open Price Item'}</button>
    `;
}

async function saveMiscItemFromDraft() {
    const draft = state.miscDraft;
    if (!draft) return;
    const rawAmount = parseFloat(String(draft.amountStr || '').replace(/,/g, ''));
    const amount = fmt.round2(rawAmount || 0);
    const note = String(draft.note || '').trim();
    if (!(amount > 0)) {
        draft.error = 'Enter an amount greater than zero.';
        sheets.update(miscSheetHtml());
        return;
    }
    if (!note) {
        draft.error = 'Enter a short note for this item.';
        sheets.update(miscSheetHtml());
        return;
    }
    const tab = activeTab();
    if (!tab) return;
    const items = [...(tab.items || [])];
    const lineData = {
        lineId: draft.lineId || fmt.uuid(),
        is_misc: true,
        note: note.slice(0, 255),
        amount,
        quantity: 1,
        product_id: null,
        unit_id: null,
        unit_short_name: null,
        discount: 0,
        discount_type: 'fixed',
    };
    if (draft.lineId) {
        const idx = items.findIndex((i) => i.lineId === draft.lineId);
        if (idx >= 0) items[idx] = lineData;
        else items.push(lineData);
    } else {
        items.push(lineData);
    }
    await saveTabItems(tab.id, items);
    sheets.close();
    state.miscDraft = null;
    renderAll();
    feedback('item_added');
    showToast(`Open price item saved · ${money(amount)}`);
}

async function removeLineWithUndo(tabId, lineId) {
    const tab = state.tabs.find((t) => t.id === tabId);
    if (!tab) return false;
    const items = [...(tab.items || [])];
    const idx = items.findIndex((i) => i.lineId === lineId);
    if (idx < 0) return false;
    const [removedItem] = items.splice(idx, 1);
    const label = removedItem.is_misc
        ? (removedItem.note || 'Open price item')
        : (productById(removedItem.product_id)?.name || 'Item');
    await saveTabItems(tabId, items);
    if (state.activeTabId === tabId) renderAll();
    const record = { tabId, item: removedItem, index: idx, expiresAt: Date.now() + 5000 };
    lastLineDeletion = record;
    showToast(`${label} removed`, 'undo', {
        duration: 5000,
        actionLabel: 'Undo',
        action: 'undo-line-delete',
        testid: 'undo-line-delete',
        onExpire: () => {
            if (lastLineDeletion === record) lastLineDeletion = null;
        },
    });
    return true;
}

async function undoLineDelete() {
    const record = lastLineDeletion;
    if (!record || Date.now() > record.expiresAt) {
        lastLineDeletion = null;
        return;
    }
    const tab = state.tabs.find((t) => t.id === record.tabId);
    if (!tab) {
        lastLineDeletion = null;
        return;
    }
    const items = [...(tab.items || [])];
    if (!items.some((i) => i.lineId === record.item.lineId)) {
        items.splice(Math.min(record.index, items.length), 0, record.item);
    }
    await saveTabItems(record.tabId, items);
    state.activeTabId = record.tabId;
    lastLineDeletion = null;
    if (sheets.getActiveName() === 'checkout') sheets.update(checkoutSheetHtml());
    renderAll();
    showToast('Item restored.');
}

async function clearCart({ message = 'Cart cleared.' } = {}) {
    const tab = activeTab();
    if (!tab || !(tab.items || []).length) return;
    await saveTabItems(tab.id, []);
    lastLineDeletion = null;
    resetCheckout();
    if (sheets.getActiveName() === 'checkout') sheets.close();
    renderAll();
    showToast(message);
}

async function voidSale() {
    await clearCart({ message: 'Cart cleared. No sale recorded.' });
}

function isSaleVoided(sale) {
    return Boolean(sale?.voided_at || sale?.status === 'Void' || sale?.sync_status === 'voided');
}

async function setCanVoidSales(value, persist = true) {
    state.canVoidSales = Boolean(value);
    if (persist) await db.meta.put({ key: 'can_void_sales', value: state.canVoidSales });
}

async function voidReceiptSale() {
    const sale = state.receipt;
    if (!sale) return;
    if (isSaleVoided(sale)) {
        showToast('Sale is already voided.', 'error');
        return;
    }
    if (!state.canVoidSales) {
        throw new Error('Void requires delete sales permission.');
    }
    const reason = String(state.receiptVoidReason || '').trim();
    if (!reason) {
        state.receiptVoidError = 'Enter a reason to void this sale.';
        if (sheets.getActiveName() === 'receipt') sheets.update(receiptSheetHtml(sale));
        return;
    }
    state.receiptVoidError = null;
    const nowIso = new Date().toISOString();

    if (sale.server_id && sale.sync_status === 'synced') {
        if (!navigator.onLine) {
            throw new Error('Void needs an online connection.');
        }
        const sessionPayload = await fetchSessionPayload();
        if (!sessionPayload?.csrfToken) {
            throw new Error('Session expired. Sign in again to void this sale.');
        }
        if (!sessionPayload.canVoidSales) {
            await setCanVoidSales(false);
            throw new Error('Void requires delete sales permission.');
        }
        const base = String(config.appUrl || '/app/pos').replace(/\/+$/, '');
        const response = await fetch(`${base}/${encodeURIComponent(sale.server_id)}/void`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': sessionPayload.csrfToken,
            },
            credentials: 'same-origin',
            body: JSON.stringify({ reason }),
        });
        let json = null;
        try {
            json = await response.json();
        } catch {
            json = null;
        }
        if (!response.ok) {
            const detail = json?.errors
                ? Object.values(json.errors).flat().join(' ')
                : (json?.message || `Void failed (${response.status})`);
            throw new Error(detail);
        }
        await db.transaction('rw', db.sales, db.products, async () => {
            const fresh = await db.sales.get(sale.client_uuid);
            if (fresh && !isSaleVoided(fresh) && !fresh.stock_released) {
                await adjustLocalStockForSale(fresh, 1, nowIso);
            }
            await db.sales.update(sale.client_uuid, {
                status: 'Void',
                payment_status: 'Void',
                paid: 0,
                due: 0,
                change: 0,
                credit_amount: 0,
                payments: [],
                voided_at: json?.sale?.voided_at || nowIso,
                void_reason: reason,
                error: null,
                stock_released: true,
            });
        });
        await reloadLocal();
        renderAll();
        const fresh = await db.sales.get(sale.client_uuid);
        state.receipt = fresh || sale;
        state.receiptVoidReason = '';
        if (sheets.getActiveName() === 'receipt') sheets.update(receiptSheetHtml(state.receipt));
        showToast('Sale voided. Stock and payments reversed.');
        sync.runSync().catch(() => {});
        return;
    }

    const fresh = await db.sales.get(sale.client_uuid);
    if (!fresh) throw new Error('Sale not found.');
    if (isSaleVoided(fresh)) return;
    await db.transaction('rw', db.sales, db.sync_queue, db.products, async () => {
        await db.sync_queue.delete(sale.client_uuid);
        if (!fresh.stock_released) {
            await adjustLocalStockForSale(fresh, 1, nowIso);
        }
        await db.sales.update(sale.client_uuid, {
            status: 'Void',
            payment_status: 'Void',
            sync_status: 'voided',
            paid: 0,
            due: 0,
            change: 0,
            credit_amount: 0,
            payments: [],
            voided_at: nowIso,
            void_reason: reason,
            error: null,
            stock_released: true,
        });
    });
    await reloadLocal();
    renderAll();
    const updated = await db.sales.get(sale.client_uuid);
    state.receipt = updated || sale;
    state.receiptVoidReason = '';
    if (sheets.getActiveName() === 'receipt') sheets.update(receiptSheetHtml(state.receipt));
    showToast('Sale voided locally. Stock restored.');
    sync.runSync().catch(() => {});
}

function startHold(el, event = null) {
    if (!el) return;
    cancelHold();
    const holdMs = Math.max(400, Number(el.dataset.holdConfirm || 800));
    const hold = {
        el,
        x: Number.isFinite(event?.clientX) ? event.clientX : null,
        y: Number.isFinite(event?.clientY) ? event.clientY : null,
        timer: null,
    };
    hold.timer = window.setTimeout(() => {
        el.classList.remove('is-holding');
        if (activeHold === hold) activeHold = null;
        handleAction(el).catch((err) => {
            console.error(err);
            showToast(err?.message || 'Action failed.', 'error');
        });
    }, holdMs);
    el.classList.add('is-holding');
    activeHold = hold;
}

function cancelHold() {
    if (!activeHold) return;
    window.clearTimeout(activeHold.timer);
    activeHold.el.classList.remove('is-holding');
    activeHold = null;
}

function openPreferencesSheet() {
    openSheet({ name: 'preferences', html: preferencesSheetHtml() });
}

function preferencesSheetHtml() {
    const p = preferences;
    const pill = (pref, value, label, active, testid, extra = '') => `
        <button type="button" data-action="pref-set" data-pref="${pref}" data-value="${value}" data-testid="${testid}" aria-pressed="${active ? 'true' : 'false'}" class="pos-pill ${active ? 'pos-pill-active' : 'pos-pill-idle'} ${extra}">${label}</button>
    `;
    return `
        <div class="flex items-center justify-between gap-2 mb-2">
            <div class="min-w-0">
                <div class="text-base font-bold">POS Preferences</div>
                <div class="text-[11px] text-stone-500">Saved on this device. Works offline.</div>
            </div>
            <button type="button" data-action="sheet-close" data-testid="preferences-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>
        <div class="space-y-2.5">
            <section class="pos-pref-group" data-testid="pref-section-audio">
                <div class="text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-2">Scanner Audio</div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold">Sound</span>
                    <button type="button" role="switch" aria-checked="${p.soundEnabled ? 'true' : 'false'}" aria-label="Scanner sound" data-action="pref-toggle" data-pref="soundEnabled" data-testid="pref-sound" class="pos-pref-switch ${p.soundEnabled ? 'is-on' : ''}">${p.soundEnabled ? 'On' : 'Off'}</button>
                </div>
                <div class="mt-1.5 flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold">Haptic Vibration</span>
                    <button type="button" role="switch" aria-checked="${p.hapticsEnabled ? 'true' : 'false'}" aria-label="Haptic vibration" data-action="pref-toggle" data-pref="hapticsEnabled" data-testid="pref-haptics" class="pos-pref-switch ${p.hapticsEnabled ? 'is-on' : ''}">${p.hapticsEnabled ? 'On' : 'Off'}</button>
                </div>
                <div class="mt-2.5">
                    <div class="text-[11px] font-semibold text-stone-500 mb-1">Volume</div>
                    <div class="grid grid-cols-3 gap-2">
                        ${pill('volume', 'low', 'Low', p.volume === 'low', 'pref-volume-low', 'text-xs')}
                        ${pill('volume', 'medium', 'Medium', p.volume === 'medium', 'pref-volume-medium', 'text-xs')}
                        ${pill('volume', 'high', 'High', p.volume === 'high', 'pref-volume-high', 'text-xs')}
                    </div>
                </div>
                <button type="button" data-action="pref-test-sound" data-testid="pref-test-sound" class="pos-btn-secondary w-full h-12 mt-2 text-sm">Test Sound</button>
            </section>
            <section class="pos-pref-group" data-testid="pref-section-theme">
                <div class="text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-2">Theme</div>
                <div class="grid grid-cols-3 gap-2">
                    ${pill('theme', 'daylight', 'Daylight', p.theme === 'daylight', 'pref-theme-daylight', 'text-[11px] leading-tight px-1')}
                    ${pill('theme', 'midnight', 'Midnight Dark', p.theme === 'midnight', 'pref-theme-midnight', 'text-[11px] leading-tight px-1')}
                    ${pill('theme', 'contrast', 'High Contrast', p.theme === 'contrast', 'pref-theme-contrast', 'text-[11px] leading-tight px-1')}
                </div>
            </section>
            <section class="pos-pref-group" data-testid="pref-section-density">
                <div class="text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-2">View Density</div>
                <div class="grid grid-cols-3 gap-2">
                    ${pill('density', 'compact', 'Compact', p.density === 'compact', 'pref-density-compact', 'text-[11px] leading-tight px-1')}
                    ${pill('density', 'comfy', 'Comfy', p.density === 'comfy', 'pref-density-comfy', 'text-[11px] leading-tight px-1')}
                    ${pill('density', 'big', 'Bigger UI', p.density === 'big', 'pref-density-big', 'text-[11px] leading-tight px-1')}
                </div>
            </section>
            <section class="pos-pref-group" data-testid="pref-section-submit">
                <div class="text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-2">Submit Safety</div>
                <div class="grid grid-cols-1 gap-2">
                    ${pill('submitSafety', 'standard', 'Standard Tap', p.submitSafety === 'standard', 'pref-submit-standard', 'w-full justify-start px-3 text-xs')}
                    ${pill('submitSafety', 'review', 'Review &amp; Confirm', p.submitSafety === 'review', 'pref-submit-review', 'w-full justify-start px-3 text-xs')}
                    ${pill('submitSafety', 'slide', 'Slide to Complete Sale', p.submitSafety === 'slide', 'pref-submit-slide', 'w-full justify-start px-3 text-xs')}
                </div>
            </section>
            <section class="pos-pref-group" data-testid="pref-section-device">
                <div class="text-[11px] font-bold uppercase tracking-wide text-stone-500 mb-2">Device</div>
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-sm font-semibold">Keep Screen Awake</div>
                        <div class="text-[11px] text-stone-500">${state.wakeLock.supported ? (state.wakeLock.active ? 'Screen Wake Lock is on.' : 'Prevent sleep during POS use.') : 'Not supported on this browser.'}</div>
                    </div>
                    <button type="button" role="switch" aria-checked="${state.wakeLock.preferred ? 'true' : 'false'}" aria-label="Keep screen awake" data-action="wake-toggle" data-testid="wake-lock-toggle" class="pos-pref-switch ${state.wakeLock.preferred ? 'is-on' : ''}" ${state.wakeLock.supported ? '' : 'disabled'}>${state.wakeLock.preferred ? 'On' : 'Off'}</button>
                </div>
            </section>
        </div>
    `;
}

/* ------------------------------------------------------------------ */
/* Shift close / cash count sheet                                      */
/* ------------------------------------------------------------------ */

function resetShiftState() {
    state.shift = {
        stage: 'loading',
        preview: null,
        counts: {},
        ewalletStr: '',
        error: null,
        confirmZ: false,
        submitting: null,
        reading: null,
    };
}

function updateShiftSheet() {
    if (state.shift && sheets.getActiveName() === 'shift') {
        sheets.update(shiftSheetHtml());
    }
}

function signedMoney(cents) {
    const value = Math.round(Number(cents) || 0);
    if (value > 0) return `+${money(value / 100)}`;
    if (value < 0) return `-${money(Math.abs(value) / 100)}`;
    return money(0);
}

async function requestShiftApi(url, { method = 'GET', body = null } = {}) {
    if (!navigator.onLine) throw new Error('Shift readings need an online connection.');
    const sessionPayload = await fetchSessionPayload();
    if (!sessionPayload?.csrfToken) throw new Error('Session expired. Sign in again.');
    const headers = {
        Accept: 'application/json',
        'X-CSRF-TOKEN': sessionPayload.csrfToken,
    };
    if (body !== null) headers['Content-Type'] = 'application/json';
    let response;
    try {
        response = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            cache: 'no-store',
            body: body !== null ? JSON.stringify(body) : undefined,
        });
    } catch {
        throw new Error('Could not reach the server. Check the connection and try again.');
    }
    let json = null;
    try {
        json = await response.json();
    } catch {
        json = null;
    }
    if (!response.ok) {
        if (response.status === 401 || response.status === 419) {
            throw new Error('Session expired. Sign in again.');
        }
        const detail = json?.errors
            ? Object.values(json.errors).flat().join(' ')
            : (json?.message || `Request failed (${response.status})`);
        throw new Error(detail);
    }
    return json || {};
}

function shiftComputed() {
    const shift = state.shift;
    const preview = shift?.preview || null;
    const reading = preview?.reading || shift?.reading?.reading || {};
    const expectedCash = Number(reading.expected_cash || 0);
    const expectedEwallet = Number(reading.ewallet_expected_total || 0);
    const cashCents = cashCountCents(shift?.counts || {});
    const ewalletRawCents = parseAmountToCents(shift?.ewalletStr ?? '');
    const ewalletCents = Number.isFinite(ewalletRawCents) ? ewalletRawCents : 0;
    return {
        expectedCash,
        expectedEwallet,
        cashCents,
        ewalletCents,
        ewalletInvalid: !Number.isFinite(ewalletRawCents),
        cashVariance: varianceCents(cashCents, expectedCash),
        ewalletVariance: varianceCents(ewalletCents, expectedEwallet),
    };
}

function validateShiftInput() {
    const shift = state.shift;
    if (!shift) return { ok: false, error: 'Shift is not ready.' };
    const badCount = Object.values(shift.counts || {}).some((raw) => {
        const value = String(raw ?? '').trim();
        return value !== '' && !/^\d+$/.test(value);
    });
    if (badCount) return { ok: false, error: 'Enter whole bill and coin counts.' };
    const computed = shiftComputed();
    if (computed.ewalletInvalid) return { ok: false, error: 'Enter a valid e-wallet amount (0 or more).' };
    return { ok: true, ...computed };
}

function updateShiftLive() {
    const shift = state.shift;
    if (!shift) return;
    const computed = shiftComputed();
    const setText = (testid, text) => {
        const el = document.querySelector(`[data-testid="${testid}"]`);
        if (el) el.textContent = text;
    };
    setText('shift-cash-counted', money(computed.cashCents / 100));
    setText('shift-cash-variance', signedMoney(computed.cashVariance));
    setText('shift-ewallet-variance', signedMoney(computed.ewalletVariance));
}

async function loadShiftPreview() {
    const shift = state.shift;
    if (!shift) return;
    shift.stage = 'loading';
    shift.error = null;
    shift.preview = null;
    shift.confirmZ = false;
    updateShiftSheet();

    if (!navigator.onLine) {
        shift.stage = 'error';
        shift.error = 'Shift readings need an online connection.';
        updateShiftSheet();
        return;
    }

    try {
        await sync.refreshQueueCount();
        if ((sync.getState().queueCount || 0) > 0) {
            await sync.runSync();
            await sync.refreshQueueCount();
        }
        const pending = sync.getState().queueCount || 0;
        if (pending > 0) {
            shift.stage = 'error';
            shift.error = `Sync ${pending} pending sale${pending === 1 ? '' : 's'} before generating a reading.`;
            updateShiftSheet();
            return;
        }
        const data = await requestShiftApi(config.shift?.previewUrl || '/app/pos/shift/preview');
        shift.preview = data;
        shift.counts = {};
        shift.ewalletStr = '';
        shift.stage = 'count';
        updateShiftSheet();
    } catch (err) {
        shift.stage = 'error';
        shift.error = err?.message || 'Could not load shift totals.';
        updateShiftSheet();
    }
}

async function openShiftSheet() {
    resetShiftState();
    openSheet({ name: 'shift', html: shiftSheetHtml() });
    await loadShiftPreview();
}

async function shiftNewCount() {
    if (!state.shift) return;
    state.shift.stage = 'loading';
    state.shift.error = null;
    state.shift.reading = null;
    state.shift.confirmZ = false;
    state.shift.counts = {};
    state.shift.ewalletStr = '';
    state.shift.preview = null;
    updateShiftSheet();
    await loadShiftPreview();
}

function requestShiftCloseConfirm() {
    const shift = state.shift;
    if (!shift || shift.submitting) return;
    const checked = validateShiftInput();
    if (!checked.ok) {
        shift.error = checked.error;
        updateShiftSheet();
        showToast(checked.error, 'error');
        return;
    }
    shift.error = null;
    shift.confirmZ = true;
    updateShiftSheet();
}

async function submitShiftReading(type) {
    const shift = state.shift;
    if (!shift || shift.submitting) return;
    const checked = validateShiftInput();
    if (!checked.ok) {
        shift.error = checked.error;
        updateShiftSheet();
        showToast(checked.error, 'error');
        return;
    }
    shift.error = null;
    shift.submitting = type;
    updateShiftSheet();
    try {
        const url = type === 'z'
            ? (config.shift?.closeUrl || '/app/pos/shift/close')
            : (config.shift?.xReadingUrl || '/app/pos/shift/x-reading');
        const json = await requestShiftApi(url, {
            method: 'POST',
            body: {
                actual_cash: fromCents(checked.cashCents),
                actual_ewallet: fromCents(checked.ewalletCents),
            },
        });
        if (state.shift !== shift) return;
        shift.reading = json;
        shift.stage = 'reading';
        shift.confirmZ = false;
        showToast(type === 'z'
            ? `Shift closed. Z-Reading #${json.z_counter} saved.`
            : 'X-Reading generated.');
    } catch (err) {
        if (state.shift !== shift) return;
        shift.error = err?.message || 'Could not generate reading.';
        shift.confirmZ = false;
        showToast(shift.error, 'error');
    } finally {
        shift.submitting = null;
        if (state.shift === shift) updateShiftSheet();
    }
}

function shiftSheetHtml() {
    const shift = state.shift;
    if (!shift) return '';

    const header = (title, subtitle) => `
        <div class="flex items-center justify-between gap-2 mb-2">
            <div class="min-w-0">
                <div class="text-base font-bold">${title}</div>
                <div class="text-[11px] text-stone-500 truncate">${fmt.escapeHtml(subtitle)}</div>
            </div>
            <button type="button" data-action="sheet-close" data-testid="shift-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>
    `;

    if (shift.stage === 'loading') {
        return `${header('Shift / Cash Count', 'Loading shift totals…')}
            <div class="py-8 text-center text-sm text-stone-500" data-testid="shift-loading"><span class="pos-spinner" aria-hidden="true"></span>Loading shift totals…</div>`;
    }

    if (shift.stage === 'error') {
        return `${header('Shift / Cash Count', 'Shift close')}
            <div class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm font-semibold text-red-700" data-testid="shift-error" role="alert">${fmt.escapeHtml(shift.error || 'Could not load shift totals.')}</div>
            <div class="mt-3 grid grid-cols-2 gap-2">
                <button type="button" data-action="shift-retry" data-testid="shift-retry" class="pos-btn-primary h-14 text-sm">Retry</button>
                <button type="button" data-action="shift-open-queue" data-testid="shift-open-queue" class="pos-btn-secondary h-14 text-sm">Sync Queue</button>
            </div>
            <button type="button" data-action="sheet-close" data-testid="shift-done" class="pos-btn-secondary w-full h-12 mt-2 text-sm">Close</button>`;
    }

    if (shift.stage === 'reading' && shift.reading) {
        return shiftReadingSheetHtml(shift.reading);
    }

    const preview = shift.preview || {};
    const reading = preview.reading || {};
    const computed = shiftComputed();
    const terminalName = preview.terminal_name || 'Default terminal';
    const readingDate = preview.reading_date || '';
    const nextCounter = preview.next_z_counter || 1;
    const expectedCash = computed.expectedCash;
    const expectedEwallet = computed.expectedEwallet;
    const countValues = shift.counts || {};
    const denomRows = SHIFT_DENOMINATIONS.map((denom) => {
        const label = Number.isInteger(denom) ? formatBillAmount(denom) : `${state.currency.symbol || '₱'}${denom.toFixed(2)}`;
        const key = String(denom);
        const testid = `shift-count-${String(denom).replace('.', '-')}`;
        return `<label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-stone-50 pl-3 pr-1.5 py-1.5">
            <span class="text-xs font-semibold tabular-nums">${fmt.escapeHtml(label)}</span>
            <input type="text" inputmode="numeric" pattern="[0-9]*" data-input="shift-count" data-denom="${fmt.escapeHtml(key)}" data-testid="${testid}" value="${fmt.escapeHtml(countValues[key] ?? '')}" class="pos-input w-[72px] px-2 text-center font-bold tabular-nums" placeholder="0" aria-label="${fmt.escapeHtml(label)} count" autocomplete="off">
        </label>`;
    }).join('');

    const errorHtml = shift.error
        ? `<div class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-xs font-semibold text-red-700" data-testid="shift-error" role="alert">${fmt.escapeHtml(shift.error)}</div>`
        : '';

    const confirmHtml = shift.confirmZ ? `
        <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 space-y-2" data-testid="shift-confirm-panel">
            <div class="text-sm font-bold">Close shift and save Z-Reading #${nextCounter}?</div>
            <div class="text-xs text-stone-700">This saves the Z-Reading and cannot be undone. Cash variance: <strong class="tabular-nums">${fmt.escapeHtml(signedMoney(computed.cashVariance))}</strong>. E-Wallet variance: <strong class="tabular-nums">${fmt.escapeHtml(signedMoney(computed.ewalletVariance))}</strong>.</div>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" data-action="shift-cancel-z" data-testid="shift-cancel-z" class="pos-btn-secondary h-12 text-sm" ${shift.submitting ? 'disabled' : ''}>Back</button>
                <button type="button" data-action="shift-confirm-z" data-testid="shift-confirm-z" class="pos-btn-primary h-12 text-sm" ${shift.submitting ? 'disabled' : ''}>${shift.submitting === 'z' ? 'Saving…' : 'Confirm Close'}</button>
            </div>
        </div>
    ` : `
        <div class="mt-3 grid grid-cols-2 gap-2">
            <button type="button" data-action="shift-generate-x" data-testid="shift-generate-x" class="pos-btn-secondary h-14 text-xs leading-tight" ${shift.submitting ? 'disabled' : ''}>${shift.submitting === 'x' ? 'Generating…' : 'Generate X-Reading'}</button>
            <button type="button" data-action="shift-close-z" data-testid="shift-close-z" class="pos-btn-primary h-14 text-xs leading-tight" ${shift.submitting ? 'disabled' : ''}>Close Shift (Z)</button>
        </div>
    `;

    return `
        ${header('Shift / Cash Count', `${terminalName} · ${readingDate} · Next Z #${nextCounter}`)}
        <div class="grid grid-cols-2 gap-2" data-testid="shift-expected">
            <div class="rounded-xl bg-stone-100 p-2.5">
                <div class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Expected Cash</div>
                <div class="text-base font-bold tabular-nums" data-testid="shift-expected-cash">${money(expectedCash)}</div>
            </div>
            <div class="rounded-xl bg-stone-100 p-2.5">
                <div class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Expected E-Wallet</div>
                <div class="text-base font-bold tabular-nums" data-testid="shift-expected-ewallet">${money(expectedEwallet)}</div>
            </div>
            <div class="rounded-xl bg-stone-100 p-2.5">
                <div class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Gross Sales</div>
                <div class="text-sm font-bold tabular-nums" data-testid="shift-gross-sales">${money(Number(reading.gross_sales || 0))}</div>
            </div>
            <div class="rounded-xl bg-stone-100 p-2.5">
                <div class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Sales</div>
                <div class="text-sm font-bold tabular-nums" data-testid="shift-sale-count">${Number(reading.sale_count || 0)}</div>
            </div>
        </div>

        <div class="mt-3 flex items-center justify-between gap-2">
            <div>
                <div class="text-xs font-bold uppercase tracking-wide text-stone-500">Cash Count</div>
                <div class="text-[11px] text-stone-500">Enter the number of bills and coins in the drawer.</div>
            </div>
            <button type="button" data-action="shift-clear-counts" data-testid="shift-clear-counts" class="pos-btn-secondary h-12 px-3 text-xs shrink-0" ${shift.submitting ? 'disabled' : ''}>Clear</button>
        </div>
        <div class="mt-1.5 grid grid-cols-2 gap-2" data-testid="shift-count-grid">${denomRows}</div>

        <div class="mt-2 rounded-xl border border-slate-200 bg-stone-50 px-3 py-2 flex items-center justify-between gap-2" data-testid="shift-cash-summary">
            <div>
                <div class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Cash Counted</div>
                <div class="text-xl font-bold tabular-nums" data-testid="shift-cash-counted">${money(computed.cashCents / 100)}</div>
            </div>
            <div class="text-right">
                <div class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Cash Variance</div>
                <div class="text-base font-bold tabular-nums" data-testid="shift-cash-variance">${fmt.escapeHtml(signedMoney(computed.cashVariance))}</div>
            </div>
        </div>

        <div class="mt-2">
            <label for="shift-ewallet" class="text-xs font-bold uppercase tracking-wide text-stone-500">E-Wallet Counted (Merchant App)</label>
            <input id="shift-ewallet" type="text" inputmode="decimal" data-input="shift-ewallet" data-testid="shift-ewallet" value="${fmt.escapeHtml(shift.ewalletStr || '')}" class="pos-input mt-1 text-right text-lg font-bold tabular-nums" placeholder="0.00" autocomplete="off" ${shift.submitting ? 'disabled' : ''}>
            <div class="mt-1 flex items-center justify-between gap-2 text-[11px] text-stone-500">
                <span data-testid="shift-ewallet-expected">Expected ${money(expectedEwallet)}</span>
                <span class="font-semibold" data-testid="shift-ewallet-variance">${fmt.escapeHtml(signedMoney(computed.ewalletVariance))}</span>
            </div>
        </div>

        ${errorHtml}
        ${confirmHtml}
    `;
}

function shiftReadingSheetHtml(data) {
    const type = data.type === 'z' ? 'z' : 'x';
    const reading = data.reading || {};
    const breakdown = reading.tender_breakdown || {};
    const zReading = data.z_reading || {};
    const zCounter = data.z_counter || zReading.z_counter || null;
    const title = `${type === 'z' ? 'Z-Reading' : 'X-Reading'}${zCounter ? ` #${zCounter}` : ''}`;
    const company = state.settings?.company_name || config.settings?.company_name || 'Jade POS';
    const address = state.settings?.company_address || config.settings?.company_address || '';
    const phone = state.settings?.company_phone || config.settings?.company_phone || '';
    const generatedBy = data.generated_by || '';
    const invoiceRange = reading.beg_invoice_no || reading.end_invoice_no
        ? `${reading.beg_invoice_no || '—'} – ${reading.end_invoice_no || '—'}`
        : '—';
    const channels = [
        ['cash', 'Cash', 'shift-reading-tender-cash'],
        ['gcash', 'GCash', 'shift-reading-tender-gcash'],
        ['maya', 'Maya', 'shift-reading-tender-maya'],
        ['qr_ph', 'QR Ph', 'shift-reading-tender-qr-ph'],
        ['card', 'Card', 'shift-reading-tender-card'],
        ['credit', 'Credit', 'shift-reading-tender-credit'],
    ];
    const tenderRows = channels.map(([key, label, testid]) => `<div class="flex justify-between gap-2"><span>${label}</span><span class="tabular-nums" data-testid="${testid}">${money(Number(breakdown[key] || 0))}</span></div>`).join('');
    const zGrandRows = type === 'z' ? `
        <div class="flex justify-between gap-2"><span>Previous Grand Total</span><span class="tabular-nums" data-testid="shift-reading-prev-grand">${money(Number(zReading.prev_grand_total || 0))}</span></div>
        <div class="flex justify-between gap-2 font-bold"><span>New Grand Total</span><span class="tabular-nums" data-testid="shift-reading-new-grand">${money(Number(zReading.new_grand_total || 0))}</span></div>
    ` : '';
    const actionButtons = type === 'x'
        ? `<button type="button" data-action="shift-print" data-testid="shift-print" class="pos-btn-primary h-14 text-sm">Print</button>
           <button type="button" data-action="shift-new-count" data-testid="shift-new-count" class="pos-btn-secondary h-14 text-sm">Recount</button>
           <button type="button" data-action="sheet-close" data-testid="shift-done" class="pos-btn-secondary col-span-2 h-12 text-sm">Done</button>`
        : `<button type="button" data-action="shift-print" data-testid="shift-print" class="pos-btn-primary h-14 text-sm">Print</button>
           <button type="button" data-action="sheet-close" data-testid="shift-done" class="pos-btn-secondary h-14 text-sm">Done</button>`;

    return `
        <div class="flex items-center justify-between gap-2 mb-3">
            <div class="min-w-0">
                <div class="text-base font-bold" data-testid="shift-reading-heading">${title}</div>
                <div class="text-[11px] text-stone-500">${type === 'z' ? 'Shift closed. Z-Reading saved.' : 'Mid-shift snapshot. Shift stays open.'}</div>
            </div>
            <button type="button" data-action="sheet-close" data-testid="shift-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>

        <div id="print-shift-reading" class="shift-print-card rounded-xl border border-dashed border-stone-300 bg-stone-50 p-3 font-mono text-xs text-stone-800" data-testid="shift-reading-card">
            <div class="text-center">
                <div class="text-sm font-bold">${fmt.escapeHtml(company)}</div>
                ${address ? `<div class="text-[11px] text-stone-500">${fmt.escapeHtml(address)}</div>` : ''}
                ${phone ? `<div class="text-[11px] text-stone-500">${fmt.escapeHtml(phone)}</div>` : ''}
                <div class="mt-1 text-sm font-bold" data-testid="shift-reading-type">${type.toUpperCase()}-READING${zCounter ? ` #${zCounter}` : ''}</div>
            </div>
            <div class="border-t border-dashed border-stone-300 pt-2 space-y-0.5">
                <div class="flex justify-between gap-2"><span>Terminal</span><span data-testid="shift-reading-terminal">${fmt.escapeHtml(data.terminal_name || 'Default terminal')}</span></div>
                <div class="flex justify-between gap-2"><span>Date</span><span data-testid="shift-reading-date">${fmt.escapeHtml(reading.reading_date || data.reading_date || '')}</span></div>
                ${zCounter ? `<div class="flex justify-between gap-2"><span>Z-Counter</span><span data-testid="shift-reading-z-counter">#${zCounter}</span></div>` : ''}
                ${generatedBy ? `<div class="flex justify-between gap-2"><span>Cashier</span><span>${fmt.escapeHtml(generatedBy)}</span></div>` : ''}
                <div class="flex justify-between gap-2"><span>Invoices</span><span data-testid="shift-reading-invoices">${fmt.escapeHtml(invoiceRange)}</span></div>
            </div>
            <div class="border-t border-dashed border-stone-300 pt-2 space-y-0.5">
                <div class="flex justify-between gap-2"><span>Gross Sales</span><span class="tabular-nums" data-testid="shift-reading-gross">${money(Number(reading.gross_sales || 0))}</span></div>
                <div class="flex justify-between gap-2"><span>Discounts</span><span class="tabular-nums" data-testid="shift-reading-discounts">${money(Number(reading.discounts_total || 0))}</span></div>
                <div class="flex justify-between gap-2"><span>VAT</span><span class="tabular-nums" data-testid="shift-reading-vat">${money(Number(reading.vat_amount || 0))}</span></div>
                <div class="flex justify-between gap-2"><span>Sales</span><span class="tabular-nums" data-testid="shift-reading-sales">${Number(reading.sale_count || 0)}</span></div>
            </div>
            <div class="border-t border-dashed border-stone-300 pt-2 space-y-0.5">
                <div class="font-bold">Tender Breakdown</div>
                ${tenderRows}
            </div>
            <div class="border-t border-dashed border-stone-300 pt-2 space-y-0.5">
                <div class="flex justify-between gap-2"><span>Expected Cash</span><span class="tabular-nums" data-testid="shift-reading-expected-cash">${money(Number(reading.expected_cash || 0))}</span></div>
                <div class="flex justify-between gap-2"><span>Actual Cash</span><span class="tabular-nums" data-testid="shift-reading-actual-cash">${money(Number(data.actual_cash || 0))}</span></div>
                <div class="flex justify-between gap-2"><span>Cash Variance</span><span class="tabular-nums" data-testid="shift-reading-cash-variance">${fmt.escapeHtml(signedMoney(Math.round(Number(data.cash_variance || 0) * 100)))}</span></div>
                <div class="flex justify-between gap-2"><span>Expected E-Wallet</span><span class="tabular-nums" data-testid="shift-reading-expected-ewallet">${money(Number(reading.ewallet_expected_total || 0))}</span></div>
                <div class="flex justify-between gap-2"><span>Actual E-Wallet</span><span class="tabular-nums" data-testid="shift-reading-actual-ewallet">${money(Number(data.actual_ewallet || 0))}</span></div>
                <div class="flex justify-between gap-2"><span>E-Wallet Variance</span><span class="tabular-nums" data-testid="shift-reading-ewallet-variance">${fmt.escapeHtml(signedMoney(Math.round(Number(data.ewallet_variance || 0) * 100)))}</span></div>
            </div>
            ${zGrandRows ? `<div class="border-t border-dashed border-stone-300 pt-2 space-y-0.5">${zGrandRows}</div>` : ''}
            <div class="border-t border-dashed border-stone-300 pt-2 text-center text-[11px] text-stone-500">${type === 'z' ? `Z-Reading #${zCounter} saved.` : 'X-Reading is a snapshot. It does not close the shift.'}</div>
        </div>

        <div class="mt-3 grid grid-cols-2 gap-2">${actionButtons}</div>
    `;
}

/* ------------------------------------------------------------------ */
/* Checkout & PH Cash sheet                                            */
/* ------------------------------------------------------------------ */

function checkoutGuardRemaining() {
    return Math.max(0, (state.checkoutGuardUntil || 0) - Date.now());
}

function isCheckoutGuarded() {
    return checkoutGuardRemaining() > 0;
}

function armCheckoutGuard() {
    state.checkoutGuardUntil = Date.now() + 300;
    if (checkoutGuardTimer) window.clearTimeout(checkoutGuardTimer);
    checkoutGuardTimer = window.setTimeout(() => {
        checkoutGuardTimer = null;
        if (sheets.getActiveName() === 'checkout' && !saleSubmissionInFlight) {
            sheets.update(checkoutSheetHtml());
        }
    }, 320);
}

function openCheckoutSheet() {
    const lines = getLines(activeTab());
    if (lines.length === 0) return;
    resetCheckout();
    armCheckoutGuard();
    openSheet({ name: 'checkout', html: checkoutSheetHtml() });
}

function currentDiscountTemplate() {
    const template = state.checkout.discountTemplate;
    return template === 'pwd' || template === 'sc' ? template : null;
}

function checkoutStoreTaxMode() {
    return pricing.normalizeStoreTaxMode(state.settings?.tax_type || state.settings?.taxType || 'vat');
}

function statutoryDiscountLabel(template = currentDiscountTemplate()) {
    if (template === 'pwd') return 'PWD';
    if (template === 'sc_pwd') return 'Senior/PWD';
    return 'Senior';
}

function birLinesForCheckout(lines) {
    return lines.map((line) => {
        if (line.is_misc) {
            return {
                unit: 'pc',
                unit_price: Number(line.amount || 0),
                quantity: 1,
                tax_class: 'vatable',
                is_basic_necessity: false,
                is_20pct_sc_pwd_eligible: true,
                promo_discount: 0,
            };
        }
        const product = line.product || {};
        const quantity = Math.max(0.0001, Number(line.quantity) || 0);
        const promo = Math.max(0, Number(line.calc?.product_discount) || 0);
        const gross = Math.max(0, Number(line.calc?.price || 0) * quantity + promo);
        const unitPrice = Number((gross / quantity).toFixed(6));
        const taxClassRaw = String(product.tax_class || 'vatable').toLowerCase().trim();
        const taxClass = ['vatable', 'vat_exempt', 'zero_rated'].includes(taxClassRaw) ? taxClassRaw : 'vatable';
        const isBasic = Boolean(product.is_basic_necessity);
        const eligible = product.is_20pct_sc_pwd_eligible === null || product.is_20pct_sc_pwd_eligible === undefined
            ? !isBasic
            : Boolean(product.is_20pct_sc_pwd_eligible);
        const rawUnit = String(line.unitInfo?.unit_short_name || line.unitInfo?.unit_name || product.unit || 'pc').toLowerCase().trim();
        let unit = 'pc';
        if (rawUnit.includes('kg') || rawUnit.includes('kilo') || ['g', 'gram', 'grams', 'l', 'liter', 'litre', 'liters', 'litres'].includes(rawUnit)) unit = 'kg';
        else if (rawUnit.includes('pack')) unit = 'pack';
        else if (rawUnit.includes('case')) unit = 'case';
        if (unit !== 'kg' && Math.abs(quantity - Math.round(quantity)) > 0.0001) unit = 'kg';
        return {
            unit,
            unit_price: unitPrice,
            quantity,
            tax_class: taxClass,
            is_basic_necessity: isBasic,
            is_20pct_sc_pwd_eligible: eligible,
            promo_discount: promo,
        };
    });
}

function checkoutTotals(lines) {
    const template = currentDiscountTemplate();
    if (template) {
        const statutory = pricing.calculateStatutoryDiscount(
            birLinesForCheckout(lines),
            template,
            checkoutStoreTaxMode(),
        );
        const subtotal = fmt.round2(lines.reduce((sum, line) => sum + Number(line.calc.sub_total || 0), 0));
        const total = fmt.round2(statutory.net_payable);
        return {
            subtotal,
            discountPercentage: 0,
            discountAmount: statutory.discount_amount,
            statutoryDiscount: fmt.round2(Math.max(0, subtotal - total)),
            taxable: total,
            taxPercentage: 0,
            taxAmount: statutory.vat_amount,
            shipping: 0,
            total,
            paid: total,
            due: 0,
            change: 0,
            applied: total,
            status: 'Paid',
            statutory,
            discountType: template,
            discountLabel: statutoryDiscountLabel(template),
        };
    }
    return cartTotals(lines, {
        taxPercentage: state.checkout.taxPercentage,
        discountPercentage: state.checkout.discountPercentage,
        paid: 0,
    });
}

function validateStatutoryCheckout({ render = true } = {}) {
    const template = currentDiscountTemplate();
    if (!template) return true;
    const name = String(state.checkout.beneficiaryName || '').trim();
    const id = String(state.checkout.beneficiaryId || '').trim();
    if (name !== '' && id !== '') {
        state.checkout.beneficiaryError = null;
        return true;
    }
    state.checkout.beneficiaryError = `Enter the ${statutoryDiscountLabel(template)} beneficiary name and OSCA/PWD ID.`;
    if (render && sheets.getActiveName() === 'checkout') sheets.update(checkoutSheetHtml());
    showToast(state.checkout.beneficiaryError, 'error');
    feedback('error');
    return false;
}

function ensureSplitRows() {
    if (!Array.isArray(state.checkout.payments) || state.checkout.payments.length === 0) {
        state.checkout.payments = [
            { id: fmt.uuid(), method: 'Cash', amountStr: '' },
            { id: fmt.uuid(), method: 'GCash', amountStr: '' },
        ];
        state.checkout.activePaymentIndex = 0;
    }
    const max = state.checkout.payments.length - 1;
    state.checkout.activePaymentIndex = Math.min(Math.max(0, Number(state.checkout.activePaymentIndex) || 0), max);
    return state.checkout.payments;
}

function selectedCheckoutCustomer() {
    if (!state.checkout.customerId) return null;
    return (state.customers || []).find((customer) => String(customer.id) === String(state.checkout.customerId)) || null;
}

function checkoutRequiresCustomer(payment) {
    if (!payment) return false;
    if (payment.creditCents > 0) return true;
    if (payment.splitMode && payment.rows.some((row) => row.credit)) return true;
    return Boolean(payment.canCover && payment.dueCents > 0);
}

function checkoutCustomerOptionsHtml() {
    const customers = state.customers || [];
    if (customers.length === 0) {
        return `<div class="px-1 py-2 text-xs text-stone-500" data-testid="checkout-customer-empty">No customers on this device. Sync while online, or add a customer in the back office.</div>`;
    }
    const query = String(state.checkout.customerQuery || '').trim().toLowerCase();
    const list = customers.filter((customer) => {
        if (!query) return true;
        return [customer.customer_name, customer.business_name, customer.tin]
            .some((value) => String(value || '').toLowerCase().includes(query));
    });
    if (list.length === 0) {
        return `<div class="px-1 py-2 text-xs text-stone-500" data-testid="checkout-customer-none">No matching customers.</div>`;
    }
    return list.map((customer) => {
        const selected = String(customer.id) === String(state.checkout.customerId);
        const meta = [
            String(customer.customer_type || '').toLowerCase() === 'b2b' ? 'B2B' : 'B2C',
            customer.business_name || '',
            customer.tin ? `TIN ${customer.tin}` : '',
        ].filter(Boolean).join(' · ');
        return `<button type="button" data-action="customer-select" data-id="${fmt.escapeHtml(customer.id)}" data-testid="customer-option-${fmt.escapeHtml(customer.id)}" class="pos-card w-full p-2 min-h-[48px] flex items-center justify-between gap-2 text-left active:bg-stone-100">
            <span class="min-w-0">
                <span class="block text-sm font-semibold truncate">${fmt.escapeHtml(customer.customer_name || 'Unnamed customer')}</span>
                <span class="block text-[11px] text-stone-500 truncate">${fmt.escapeHtml(meta)}</span>
            </span>
            ${selected ? '<span class="shrink-0 text-[11px] font-semibold text-emerald-700">Selected</span>' : ''}
        </button>`;
    }).join('');
}

function checkoutCustomerSectionHtml(payment) {
    const requiresCustomer = checkoutRequiresCustomer(payment);
    if (!requiresCustomer && !state.checkout.customerId) return '';
    const selected = selectedCheckoutCustomer();
    const name = selected?.customer_name || state.checkout.customerName || '';
    const showError = requiresCustomer && !state.checkout.customerId;
    const pickerOpen = Boolean(state.checkout.customerPickerOpen);
    return `
        <div class="mt-1.5 rounded-xl border ${showError ? 'border-red-200 bg-red-50' : 'border-emerald-200 bg-emerald-50'} p-2" data-testid="checkout-customer">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Utang customer</div>
                    <div class="text-sm font-semibold truncate" data-testid="checkout-customer-name">${name ? fmt.escapeHtml(name) : 'Not selected'}</div>
                </div>
                <button type="button" data-action="customer-open" data-testid="checkout-customer-select" class="pos-btn-secondary h-12 px-3 text-xs shrink-0">${name ? 'Change' : 'Select'}</button>
            </div>
            ${showError ? `<div class="mt-1 text-[11px] font-semibold text-red-600" data-testid="checkout-customer-error">${fmt.escapeHtml(state.checkout.customerError || 'Select a customer for this Utang sale.')}</div>` : ''}
            ${pickerOpen ? `
            <div class="mt-2 rounded-xl border border-slate-200 bg-white p-2" data-testid="checkout-customer-picker">
                <input type="text" data-input="checkout-customer-search" data-testid="checkout-customer-search" value="${fmt.escapeHtml(state.checkout.customerQuery || '')}" class="pos-input" placeholder="Search customer name, business, TIN" autocomplete="off">
                <div class="mt-1.5 max-h-40 overflow-y-auto overscroll-contain space-y-1.5" data-testid="checkout-customer-options">${checkoutCustomerOptionsHtml()}</div>
                <div class="mt-1.5 grid grid-cols-2 gap-2">
                    <button type="button" data-action="customer-clear" data-testid="checkout-customer-clear" class="pos-btn-secondary h-12 text-xs">Clear</button>
                    <button type="button" data-action="customer-close" data-testid="checkout-customer-close" class="pos-btn-secondary h-12 text-xs">Cancel</button>
                </div>
            </div>` : ''}
        </div>
    `;
}

function validateCheckoutCustomer(payment, { render = true } = {}) {
    if (!checkoutRequiresCustomer(payment)) return true;
    if (selectedCheckoutCustomer()) {
        state.checkout.customerError = null;
        return true;
    }
    state.checkout.customerError = 'Select a customer for this Utang sale.';
    if (render && sheets.getActiveName() === 'checkout') sheets.update(checkoutSheetHtml());
    showToast(state.checkout.customerError, 'error');
    feedback('error');
    return false;
}

function checkoutPaymentState(totals) {
    const totalCents = toCents(totals.total);
    const allowPartial = Boolean(config.defaults?.allow_partial);

    if (state.checkout.splitMode) {
        const rows = ensureSplitRows();
        let coveredCents = 0;
        let paidCents = 0;
        let creditCents = 0;
        const normalized = rows.map((row, index) => {
            const raw = parseFloat(String(row.amountStr ?? '').replace(/,/g, ''));
            const amountCents = Math.max(0, Number.isFinite(raw) ? Math.round(raw * 100) : 0);
            const method = row.method || 'Cash';
            const credit = isCreditMethod(method);
            coveredCents += amountCents;
            if (credit) creditCents += amountCents;
            else paidCents += amountCents;
            return { index, method, cents: amountCents, credit, label: paymentMethodLabel(method) };
        });
        const remainingCents = totalCents - coveredCents;
        const dueCents = Math.max(0, totalCents - paidCents);
        const canCover = remainingCents === 0 || (allowPartial && remainingCents > 0);
        const paidRows = normalized.filter((row) => !row.credit);
        let primaryMethod = normalized[0]?.method || 'Cash';
        if (normalized.length > 1) {
            primaryMethod = paidRows.some((row) => row.method === 'Cash')
                ? 'Cash'
                : (paidRows[0]?.method || primaryMethod);
        }
        return {
            splitMode: true,
            rows: normalized,
            rawRows: rows,
            totalCents,
            coveredCents,
            paidCents,
            creditCents,
            remainingCents,
            dueCents,
            changeCents: 0,
            allowPartial,
            canCover,
            paid: fromCents(paidCents),
            credit: fromCents(creditCents),
            change: 0,
            due: fromCents(dueCents),
            remaining: fromCents(Math.max(0, remainingCents)),
            over: fromCents(Math.max(0, -remainingCents)),
            primaryMethod,
        };
    }

    const rawPaid = parseFloat(String(state.checkout.paidStr || '0').replace(/,/g, ''));
    const paidCents = Math.max(0, Number.isFinite(rawPaid) ? Math.round(rawPaid * 100) : 0);
    const changeCents = Math.max(0, paidCents - totalCents);
    const dueCents = Math.max(0, totalCents - paidCents);
    const remainingCents = Math.max(0, totalCents - paidCents);
    const canCover = paidCents >= totalCents || allowPartial;
    return {
        splitMode: false,
        rows: [],
        rawRows: [],
        totalCents,
        coveredCents: paidCents,
        paidCents,
        creditCents: 0,
        remainingCents,
        dueCents,
        changeCents,
        allowPartial,
        canCover,
        paid: fromCents(paidCents),
        credit: 0,
        change: fromCents(changeCents),
        due: fromCents(dueCents),
        remaining: fromCents(remainingCents),
        over: fromCents(Math.max(0, paidCents - totalCents)),
        primaryMethod: 'Cash',
    };
}

function formatBillAmount(amount) {
    const n = Number(amount) || 0;
    if (!Number.isInteger(n)) return money(n);
    const separator = state.currency.thousand_separator ?? ',';
    const symbol = state.currency.symbol ?? '₱';
    const grouped = String(Math.abs(Math.round(n))).replace(/\B(?=(\d{3})+(?!\d))/g, separator);
    return `${n < 0 ? '-' : ''}${symbol}${grouped}`;
}

function quickBillCentsList(totalCents, { split = false, availableCents = 0 } = {}) {
    if (split) {
        const available = Math.max(0, Math.round(availableCents));
        const options = [{ label: 'Exact', testid: 'exact', cents: available }];
        if (available > 0) {
            for (const denom of [2000, 1000, 500, 200, 100, 50, 20]) {
                const cents = denom * 100;
                if (cents < available && options.length < 5) {
                    options.push({ label: formatBillAmount(denom), testid: String(denom), cents });
                }
            }
        }
        return options;
    }

    const exact = Math.max(0, Math.round(totalCents));
    const options = [{ label: 'Exact', testid: 'exact', cents: exact }];
    if (exact <= 0) {
        for (const denom of [20, 50, 100, 200]) {
            options.push({ label: formatBillAmount(denom), testid: String(denom), cents: denom * 100 });
        }
        return options;
    }

    const ladder = exact < 100000
        ? [5000, 10000, 20000, 50000, 100000]
        : [5000, 10000, 50000, 100000, 200000];
    const seen = new Set([exact]);
    const candidates = [];
    for (const step of ladder) {
        const value = Math.ceil((exact + 1) / step) * step;
        if (value > exact && !seen.has(value)) {
            seen.add(value);
            candidates.push(value);
        }
    }
    candidates.sort((a, b) => a - b);
    for (const cents of candidates.slice(0, 4)) {
        const amount = fromCents(cents);
        options.push({
            label: formatBillAmount(amount),
            testid: Number.isInteger(amount) ? String(amount) : amount.toFixed(2),
            cents,
        });
    }
    return options;
}

function splitAvailableCents(totalCents) {
    if (!state.checkout.splitMode) return totalCents;
    const rows = ensureSplitRows();
    const activeIndex = state.checkout.activePaymentIndex || 0;
    let otherCents = 0;
    rows.forEach((row, index) => {
        if (index === activeIndex) return;
        const raw = parseFloat(String(row.amountStr ?? '').replace(/,/g, ''));
        otherCents += Math.max(0, Number.isFinite(raw) ? Math.round(raw * 100) : 0);
    });
    return Math.max(0, totalCents - otherCents);
}

function quickBillsHtml(payment) {
    const options = payment.splitMode
        ? quickBillCentsList(payment.totalCents, { split: true, availableCents: splitAvailableCents(payment.totalCents) })
        : quickBillCentsList(payment.totalCents);
    const splitToggle = `<button type="button" data-action="toggle-split" data-testid="toggle-split" aria-pressed="${state.checkout.splitMode ? 'true' : 'false'}" class="pos-pill shrink-0 px-3 text-[11px] ${state.checkout.splitMode ? 'pos-pill-active' : 'pos-pill-idle'}">Split</button>`;
    const bills = options.map((b) => `<button type="button" data-action="quick-bill" data-value="${b.cents}" data-testid="quick-bill-${fmt.escapeHtml(b.testid)}" class="pos-pill flex-1 min-w-[48px] px-1 text-[11px] pos-pill-idle">${fmt.escapeHtml(b.label)}</button>`).join('');
    return splitToggle + bills;
}

function singlePaymentHtml(payment) {
    const short = payment.remainingCents > 0 ? payment.remaining : 0;
    return `
        <div class="mt-1.5 grid grid-cols-2 gap-2">
            <div class="rounded-xl bg-stone-100 px-2.5 py-1.5">
                <div class="text-[10px] uppercase tracking-wide text-stone-500">Tendered</div>
                <div class="text-xl font-bold leading-6 tabular-nums" data-testid="tendered-readout">${money(payment.paid)}</div>
            </div>
            <div class="rounded-xl bg-emerald-600 text-white px-2.5 py-1.5">
                <div class="flex items-center justify-between gap-1 text-[10px] uppercase tracking-wide text-emerald-100">
                    <span>Change Due</span>
                    ${short > 0 ? `<span class="normal-case font-semibold text-amber-200 tabular-nums" data-testid="balance-due">Balance ${money(short)}</span>` : ''}
                </div>
                <div class="text-xl font-bold leading-6 tabular-nums" data-testid="change-due">${money(payment.change)}</div>
            </div>
        </div>

        <div class="mt-1.5 grid grid-cols-3 gap-2" data-testid="checkout-keypad">${keypadHtml('checkout', true)}</div>
    `;
}

function splitPaymentHtml(payment) {
    const methods = configuredPaymentMethods();
    const rows = payment.rawRows.map((row, index) => {
        const active = index === state.checkout.activePaymentIndex;
        const selectedMethod = methods.includes(row.method) ? row.method : methods[0];
        return `<div class="pos-split-row pos-card px-2 py-2 flex items-center gap-1.5 ${active ? 'is-active' : ''}" data-testid="split-row" data-index="${index}">
            <select data-input="split-method" data-index="${index}" data-testid="split-method-${index}" aria-label="Payment method ${index + 1}" class="pos-input h-12 min-h-[48px] flex-1 min-w-0 px-2 text-sm">
                ${methods.map((m) => `<option value="${fmt.escapeHtml(m)}" ${m === selectedMethod ? 'selected' : ''}>${fmt.escapeHtml(paymentMethodLabel(m))}</option>`).join('')}
            </select>
            <input type="text" inputmode="decimal" data-input="split-amount" data-index="${index}" data-testid="split-amount-${index}" value="${fmt.escapeHtml(row.amountStr || '')}" placeholder="0.00" aria-label="Amount ${index + 1}" class="pos-input h-12 min-h-[48px] w-24 flex-none px-2 text-right tabular-nums">
            <button type="button" data-action="split-remove-row" data-index="${index}" data-testid="split-remove-${index}" class="pos-btn-secondary w-12 px-0 text-base text-red-600" aria-label="Remove payment ${index + 1}" ${payment.rawRows.length <= 1 ? 'disabled' : ''}>✕</button>
        </div>`;
    }).join('');

    return `
        <div class="mt-1.5 rounded-xl bg-stone-100 px-2.5 py-2 grid grid-cols-3 gap-2 tabular-nums" data-testid="split-summary">
            <div><div class="text-[10px] uppercase tracking-wide text-stone-500">Remaining</div><div class="text-base font-bold" data-testid="split-remaining">${money(payment.remaining)}</div></div>
            <div><div class="text-[10px] uppercase tracking-wide text-stone-500">Paid</div><div class="text-base font-bold" data-testid="split-paid">${money(payment.paid)}</div></div>
            <div><div class="text-[10px] uppercase tracking-wide text-stone-500">Utang / Due</div><div class="text-base font-bold" data-testid="split-due">${money(payment.due)}</div></div>
        </div>
        <div class="${payment.over > 0 ? '' : 'hidden'} mt-1 text-xs font-semibold text-red-600" data-testid="split-over" role="alert">${payment.over > 0 ? `Over by ${money(payment.over)}. Split payments must equal the total.` : ''}</div>
        <div class="mt-1.5 space-y-1.5" data-testid="split-rows">${rows}</div>
        <button type="button" data-action="split-add-row" data-testid="split-add-row" class="pos-btn-secondary w-full h-12 mt-1.5 text-xs">+ Add payment row</button>
        <div class="mt-1.5 grid grid-cols-3 gap-2" data-testid="checkout-keypad">${keypadHtml('checkout', true)}</div>
    `;
}

function checkoutSummaryStrip(lines, totals, paid, change) {
    return `
        <div class="mt-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-2.5 py-2 tabular-nums" data-testid="pre-submit-summary">
            <div class="text-[10px] font-bold uppercase tracking-wide text-emerald-700 mb-1">Review &amp; Confirm</div>
            <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-stone-700">
                <span>Items <strong class="text-stone-900" data-testid="summary-items">${lines.length}</strong></span>
                <span aria-hidden="true">•</span>
                <span>Total <strong class="text-stone-900" data-testid="summary-total">${money(totals.total)}</strong></span>
                <span aria-hidden="true">•</span>
                <span>Tendered <strong class="text-stone-900" data-testid="summary-tendered">${money(paid)}</strong></span>
                <span aria-hidden="true">•</span>
                <span>Change <strong class="text-stone-900" data-testid="summary-change">${money(change)}</strong></span>
            </div>
        </div>
    `;
}

function stockWarningHtml(issues) {
    if (!issues.length) return '';
    return `<div class="mt-1.5 rounded-xl border border-red-200 bg-red-50 p-2 space-y-1 text-[11px] font-semibold text-red-700" data-testid="stock-warning">${issues.map((issue) => `<div data-testid="stock-warning-item">Not enough stock for ${fmt.escapeHtml(issue.product.name)}: need ${fmt.formatQty(issue.required)} ${fmt.escapeHtml(issue.product.unit)} but only ${fmt.formatQty(issue.available)} ${fmt.escapeHtml(issue.product.unit)} left.</div>`).join('')}</div>`;
}

function checkoutSheetHtml() {
    const lines = getLines(activeTab());
    const totals = checkoutTotals(lines);
    const payment = checkoutPaymentState(totals);
    const paid = payment.paid;
    const change = payment.change;
    const issues = computeStockIssues(lines, state.products, state.tabs, state.activeTabId);
    const requiresCustomer = checkoutRequiresCustomer(payment);
    const customerReady = !requiresCustomer || Boolean(state.checkout.customerId);
    const canComplete = lines.length > 0 && issues.length === 0 && payment.canCover && customerReady;
    const submitMode = preferences.submitSafety;
    const reviewing = submitMode === 'review' && Boolean(state.checkout.reviewing);
    const guarded = isCheckoutGuarded() || saleSubmissionInFlight;
    const canSubmit = canComplete && !guarded;

    const headerHtml = `
        <div class="flex items-center justify-between gap-2 mb-1">
            <div class="text-base font-bold min-w-0 truncate">Checkout &amp; Cash</div>
            <div class="flex items-center gap-2 shrink-0">
                <button type="button" data-action="void-sale" data-hold-confirm="800" data-testid="void-sale" class="pos-btn-ghost pos-hold-btn h-12 px-2 text-[11px] text-red-600" aria-label="Hold for 0.8 seconds to void this sale">Hold to Void</button>
                <button type="button" data-action="sheet-close" data-testid="sheet-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
            </div>
        </div>
    `;

    if (reviewing) {
        return `
            ${headerHtml}
            ${checkoutSummaryStrip(lines, totals, paid, change)}
            ${stockWarningHtml(issues)}
            <button type="button" data-action="complete-sale" data-testid="complete-sale" class="pos-btn-primary w-full h-12 mt-2 text-base" ${canSubmit ? '' : 'disabled'}>Confirm Sale</button>
            <button type="button" data-action="review-back" data-testid="review-back" class="pos-btn-secondary w-full h-12 mt-1.5 text-sm">Back to Edit</button>
        `;
    }

    const taxValues = Array.from(new Set([0, 5, 12, defaultTaxRate()])).sort((a, b) => a - b);
    const discountValues = [0, 5, 10];
    const template = currentDiscountTemplate();
    const isStatutory = Boolean(template);

    return `
        ${headerHtml}

        <div class="grid grid-cols-2 gap-2" data-testid="checkout-adjustments">
            <div class="min-w-0">
                <div class="text-[10px] font-semibold uppercase tracking-wide text-stone-500">Tax</div>
                <div class="mt-0.5 flex gap-1.5 overflow-x-auto no-scrollbar">
                    ${taxValues.map((v) => `<button type="button" data-action="tax-pill" data-value="${v}" data-testid="tax-pill-${v}" class="pos-pill w-12 shrink-0 px-0 text-xs ${!isStatutory && state.checkout.taxPercentage === v ? 'pos-pill-active' : 'pos-pill-idle'}" ${isStatutory ? 'disabled' : ''}>${v}%</button>`).join('')}
                </div>
            </div>
            <div class="min-w-0">
                <div class="text-[10px] font-semibold uppercase tracking-wide text-stone-500">Discount</div>
                <div class="mt-0.5 flex gap-1.5 overflow-x-auto no-scrollbar">
                    <button type="button" data-action="discount-template" data-template="sc" data-testid="discount-template-senior" class="pos-pill shrink-0 px-2.5 text-xs ${template === 'sc' ? 'pos-pill-active' : 'pos-pill-idle'}">Senior</button>
                    <button type="button" data-action="discount-template" data-template="pwd" data-testid="discount-template-pwd" class="pos-pill shrink-0 px-2.5 text-xs ${template === 'pwd' ? 'pos-pill-active' : 'pos-pill-idle'}">PWD</button>
                    ${discountValues.map((v) => `<button type="button" data-action="discount-pill" data-value="${v}" data-testid="discount-pill-${v}" class="pos-pill w-12 shrink-0 px-0 text-xs ${!isStatutory && state.checkout.discountPercentage === v ? 'pos-pill-active' : 'pos-pill-idle'}">${v}%</button>`).join('')}
                </div>
            </div>
        </div>

        ${isStatutory ? `
        <div class="mt-1.5 rounded-xl border border-emerald-200 bg-emerald-50 p-2" data-testid="statutory-discount-panel">
            <div class="text-[11px] font-semibold text-emerald-800" data-testid="statutory-discount-note">${totals.discountLabel} discount applied. Enter beneficiary details.</div>
            <div class="mt-1 grid grid-cols-2 gap-1.5">
                <input type="text" data-input="beneficiary-name" data-testid="beneficiary-name" class="pos-input h-12 min-w-0 px-2 text-sm" placeholder="Beneficiary name" autocomplete="off" value="${fmt.escapeHtml(state.checkout.beneficiaryName || '')}">
                <input type="text" data-input="beneficiary-id" data-testid="beneficiary-id" class="pos-input h-12 min-w-0 px-2 text-sm" placeholder="OSCA / PWD ID" autocomplete="off" value="${fmt.escapeHtml(state.checkout.beneficiaryId || '')}">
            </div>
            ${state.checkout.beneficiaryError ? `<div class="mt-1 text-[11px] font-semibold text-red-600" data-testid="beneficiary-error">${fmt.escapeHtml(state.checkout.beneficiaryError)}</div>` : ''}
        </div>` : ''}

        <div class="mt-1.5 rounded-xl bg-stone-100 px-2.5 py-2 flex items-center justify-between gap-3 tabular-nums">
            <div class="min-w-0 flex-1 text-[11px] leading-4 text-stone-500">
                <div class="flex justify-between gap-2"><span>Subtotal</span><span class="text-stone-700" data-testid="checkout-subtotal">${money(totals.subtotal)}</span></div>
                ${isStatutory
                    ? `<div class="flex justify-between gap-2"><span>${totals.discountLabel} discount</span><span class="text-stone-700" data-testid="checkout-discount">-${money(totals.statutoryDiscount)}</span></div>
                <div class="flex justify-between gap-2"><span>VAT</span><span class="text-stone-700" data-testid="checkout-tax">${money(totals.taxAmount)}</span></div>`
                    : `<div class="flex justify-between gap-2"><span>Discount (${totals.discountPercentage}%)</span><span class="text-stone-700" data-testid="checkout-discount">-${money(totals.discountAmount)}</span></div>
                <div class="flex justify-between gap-2"><span>Tax (${totals.taxPercentage}%)</span><span class="text-stone-700" data-testid="checkout-tax">${money(totals.taxAmount)}</span></div>`}
            </div>
            <div class="shrink-0 text-right border-l border-slate-200 pl-3">
                <div class="text-[10px] uppercase tracking-wide text-stone-500">Total</div>
                <div class="text-lg font-bold leading-6" data-testid="checkout-total">${money(totals.total)}</div>
            </div>
        </div>

        <div class="mt-1.5 flex gap-2 overflow-x-auto no-scrollbar" data-testid="quick-bills">${quickBillsHtml(payment)}</div>

        ${state.checkout.splitMode ? splitPaymentHtml(payment) : singlePaymentHtml(payment)}

        ${checkoutCustomerSectionHtml(payment)}

        ${stockWarningHtml(issues)}
        ${submitMode === 'review' ? checkoutSummaryStrip(lines, totals, paid, change) : ''}

        ${submitMode === 'slide' ? `
            <div class="mt-2 rounded-xl border border-slate-200 bg-stone-50 p-2.5" data-testid="slide-submit-wrap">
                <div class="flex items-center justify-between gap-2 text-xs font-semibold text-stone-700">
                    <span>Slide to Complete Sale</span>
                    <span data-testid="slide-status">${guarded ? 'Wait a moment…' : 'Slide to confirm'}</span>
                </div>
                <input type="range" min="0" max="100" step="1" value="0" data-input="slide-complete" data-testid="slide-to-complete" class="pos-slider" aria-label="Slide to Complete Sale" ${canSubmit ? '' : 'disabled'}>
            </div>
        ` : `<button type="button" data-action="complete-sale" data-testid="complete-sale" class="pos-btn-primary w-full h-12 mt-1.5 text-base" ${canSubmit ? '' : 'disabled'}>${submitMode === 'review' ? 'Review &amp; Confirm' : 'Complete Sale'}</button>`}
    `;
}

function applyQuickBill(valueCents) {
    const lines = getLines(activeTab());
    const totals = checkoutTotals(lines);
    const payment = checkoutPaymentState(totals);
    const cents = Math.max(0, Math.round(Number(valueCents) || 0));

    if (state.checkout.splitMode) {
        ensureSplitRows();
        const index = state.checkout.activePaymentIndex;
        const available = splitAvailableCents(payment.totalCents);
        const applied = Math.min(cents, available);
        state.checkout.payments[index].amountStr = fromCents(applied).toFixed(2);
        const nextPayment = checkoutPaymentState(totals);
        if (nextPayment.remainingCents > 0) {
            const nextEmpty = state.checkout.payments.findIndex((row, i) => i > index && !String(row.amountStr || '').trim());
            if (nextEmpty >= 0) state.checkout.activePaymentIndex = nextEmpty;
            else if (index + 1 < state.checkout.payments.length) state.checkout.activePaymentIndex = index + 1;
        }
    } else {
        state.checkout.paidStr = fromCents(cents).toFixed(2);
    }
    state.checkout.reviewing = false;
}

function updateCheckoutLive() {
    if (sheets.getActiveName() !== 'checkout') return;
    const lines = getLines(activeTab());
    const totals = checkoutTotals(lines);
    const payment = checkoutPaymentState(totals);
    const issues = computeStockIssues(lines, state.products, state.tabs, state.activeTabId);
    const requiresCustomer = checkoutRequiresCustomer(payment);
    const hasCustomer = Boolean(state.checkout.customerId);
    const needsCustomerBlock = requiresCustomer || hasCustomer;
    const hasCustomerBlock = Boolean(document.querySelector('[data-testid="checkout-customer"]'));
    if (needsCustomerBlock !== hasCustomerBlock) {
        sheets.update(checkoutSheetHtml());
        return;
    }
    const canComplete = lines.length > 0 && issues.length === 0 && payment.canCover && (!requiresCustomer || hasCustomer);

    if (state.checkout.splitMode) {
        const setText = (testid, text) => {
            const el = document.querySelector(`[data-testid="${testid}"]`);
            if (el) el.textContent = text;
        };
        setText('split-remaining', money(payment.remaining));
        setText('split-paid', money(payment.paid));
        setText('split-due', money(payment.due));
        const overEl = document.querySelector('[data-testid="split-over"]');
        if (overEl) {
            overEl.textContent = payment.over > 0 ? `Over by ${money(payment.over)}. Split payments must equal the total.` : '';
            overEl.classList.toggle('hidden', !(payment.over > 0));
        }
        const bills = document.querySelector('[data-testid="quick-bills"]');
        if (bills) bills.innerHTML = quickBillsHtml(payment);
    }

    const guarded = isCheckoutGuarded() || saleSubmissionInFlight;
    const canSubmit = canComplete && !guarded;
    const completeBtn = document.querySelector('[data-testid="complete-sale"]');
    if (completeBtn) completeBtn.disabled = !canSubmit;
    const slideInput = document.querySelector('[data-testid="slide-to-complete"]');
    if (slideInput) slideInput.disabled = !canSubmit;
}

function handleSlideCommit(input) {
    if (!input || input.dataset.loading === '1') return;
    if (isCheckoutGuarded()) {
        input.value = '0';
        return;
    }
    if (Number(input.value || 0) < 95) return;
    input.dataset.loading = '1';
    completeSale().then((completed) => {
        if (completed || !input.isConnected) return;
        input.dataset.loading = '0';
        input.value = '0';
        input.disabled = isCheckoutGuarded();
        const status = document.querySelector('[data-testid="slide-status"]');
        if (status) status.textContent = isCheckoutGuarded() ? 'Wait a moment…' : 'Slide to confirm';
    }).catch((err) => {
        console.error(err);
        if (input.isConnected) {
            input.dataset.loading = '0';
            input.value = '0';
            input.disabled = false;
        }
        showToast(err?.message || 'Sale failed.', 'error');
    });
}

async function completeSale() {
    if (saleSubmissionInFlight) return false;
    if (isCheckoutGuarded()) return false;
    const tab = activeTab();
    const lines = getLines(tab);
    if (!tab || lines.length === 0) return false;

    const totals = checkoutTotals(lines);
    const payment = checkoutPaymentState(totals);
    if (!payment.canCover) {
        feedback('error');
        return false;
    }
    if (!validateStatutoryCheckout()) return false;
    if (!validateCheckoutCustomer(payment)) return false;

    const attachedCustomer = selectedCheckoutCustomer();
    const statutory = Boolean(currentDiscountTemplate());
    const beneficiaryName = statutory ? String(state.checkout.beneficiaryName || '').trim() : null;
    const beneficiaryId = statutory ? String(state.checkout.beneficiaryId || '').trim() : null;

    saleSubmissionInFlight = true;
    const completeButton = document.querySelector('[data-testid="complete-sale"]');
    const slideInput = document.querySelector('[data-testid="slide-to-complete"]');
    const slideStatus = document.querySelector('[data-testid="slide-status"]');
    let originalButtonHtml = null;
    if (completeButton) {
        originalButtonHtml = completeButton.innerHTML;
        completeButton.disabled = true;
        completeButton.setAttribute('aria-busy', 'true');
        completeButton.innerHTML = '<span class="pos-spinner" aria-hidden="true"></span><span>Processing…</span>';
    }
    if (slideInput) {
        slideInput.disabled = true;
        slideInput.dataset.loading = '1';
    }
    if (slideStatus) slideStatus.textContent = 'Processing sale…';

    let completed = false;
    try {
    const freshProducts = await db.products.toArray();
    const freshTabs = await db.carts.toArray();
    const stockIssues = computeStockIssues(lines, freshProducts, freshTabs, tab.id);
    if (stockIssues.length > 0) {
        await reloadLocal();
        if (sheets.getActiveName() === 'checkout') sheets.update(checkoutSheetHtml());
        showToast(`Not enough stock for ${stockIssues[0].product.name}.`, 'error');
        feedback('error');
        return false;
    }

    const now = new Date();
    const clientUuid = fmt.uuid();
    const clientTempRef = fmt.uuid();
    const receiptNumber = fmt.offlineReceiptNumber(now);
    const splitPayloadPayments = payment.splitMode
        ? payment.rows.filter((row) => row.cents > 0).map((row) => ({
            method: row.method,
            amount: fromCents(row.cents),
        }))
        : null;
    const payload = {
        client_uuid: clientUuid,
        client_temp_ref: clientTempRef,
        date: fmt.todayLocal(now),
        ...(attachedCustomer ? { customer_id: Number(attachedCustomer.id) } : {}),
        tax_percentage: totals.taxPercentage,
        discount_percentage: totals.discountPercentage,
        ...(statutory ? {
            discount_type: totals.discountType,
            beneficiary_name: beneficiaryName,
            beneficiary_id_no: beneficiaryId,
        } : {}),
        shipping_amount: 0,
        paid_amount: fromCents(payment.paidCents),
        payment_method: payment.primaryMethod || 'Cash',
        ...(splitPayloadPayments ? { payments: splitPayloadPayments } : {}),
        pricing_mode: tabPricingMode(tab),
        sale_channel: tabPricingMode(tab).toLowerCase(),
        note: null,
        items: lines.map((line) => {
            if (line.is_misc) {
                return {
                    is_misc: true,
                    quantity: 1,
                    amount: fmt.round2(line.amount),
                    note: line.note,
                };
            }
            const discountType = line.discount_type || 'fixed';
            const rawDiscount = Number(line.discount || 0);
            const discount = discountType === 'percentage' && (!Number.isFinite(rawDiscount) || rawDiscount > 100)
                ? 100
                : rawDiscount;
            return {
                product_id: Number(line.product.id),
                unit_id: line.unitInfo.unit_id !== null && line.unitInfo.unit_id !== undefined ? Number(line.unitInfo.unit_id) : null,
                unit_short_name: line.unitInfo.unit_short_name,
                quantity: line.quantity,
                discount,
                discount_type: discountType,
            };
        }),
    };

    const localPaidPayments = payment.splitMode
        ? payment.rows.filter((row) => !row.credit && row.cents > 0).map((row) => ({
            method: row.method,
            label: row.label,
            amount: fromCents(row.cents),
        }))
        : [];

    const saleRecord = queue.createQueuedSaleRecord({
        client_uuid: clientUuid,
        receipt_number: receiptNumber,
        date: payload.date,
        created_at: now.toISOString(),
        mode: tab.mode || 'B2C',
        sale_channel: tabPricingMode(tab).toLowerCase(),
        customer_id: attachedCustomer ? Number(attachedCustomer.id) : null,
        customer_name: attachedCustomer?.customer_name || null,
        is_split: payment.splitMode,
        items: lines.map((line) => (line.is_misc ? ({
            product_id: null,
            is_misc: true,
            name: line.note,
            note: line.note,
            unit_id: null,
            unit_short_name: '',
            conversion_factor: 0,
            base_quantity: 0,
            quantity: 1,
            price: line.amount,
            sub_total: line.amount,
            discount: 0,
            discount_type: 'fixed',
        }) : ({
            product_id: line.product.id,
            name: line.product.name,
            unit_id: line.unitInfo.unit_id,
            unit_short_name: line.unitInfo.unit_short_name,
            conversion_factor: line.calc.conversion_factor,
            base_quantity: line.calc.base_quantity,
            quantity: line.quantity,
            price: line.calc.price,
            sub_total: line.calc.sub_total,
            discount: Number(line.discount || 0),
            discount_type: line.discount_type || 'fixed',
        }))),
        subtotal: totals.subtotal,
        discount_percentage: totals.discountPercentage,
        discount_amount: totals.discountAmount,
        discount_type: statutory ? totals.discountType : 'none',
        beneficiary_name: beneficiaryName,
        beneficiary_id_no: beneficiaryId,
        ...(statutory ? {
            vatable_sales: totals.statutory.vatable_sales,
            vat_exempt_sales: totals.statutory.vat_exempt_sales,
            zero_rated_sales: totals.statutory.zero_rated_sales,
            vat_amount: totals.statutory.vat_amount,
        } : {}),
        tax_percentage: totals.taxPercentage,
        tax_amount: statutory ? 0 : totals.taxAmount,
        total: totals.total,
        paid: payment.paid,
        change: payment.change,
        due: payment.due,
        credit_amount: payment.credit,
        payments: localPaidPayments,
        payment_method: payload.payment_method,
        server_id: null,
        server_reference: null,
        synced_at: null,
        error: null,
    }, { clientTempRef, now: now.getTime() });

    await db.transaction('rw', db.sales, db.sync_queue, db.products, db.carts, async () => {
        await db.sales.put(saleRecord);
        await db.sync_queue.put(queue.createSyncQueueEntry({
            clientUuid,
            clientTempRef,
            payload,
            createdAt: now.toISOString(),
        }));

        for (const line of lines) {
            if (line.is_misc || line.product_id === null || line.product_id === undefined) continue;
            const product = await db.products.get(String(line.product.id));
            if (product) {
                const nextQty = fmt.round3(Math.max(0, Number(product.quantity || 0) - Number(line.calc.base_quantity || 0)));
                await db.products.update(String(line.product.id), { quantity: nextQty });
            }
        }

        await db.carts.update(tab.id, { items: [], updated_at: now.toISOString() });
    });

    resetCheckout();
    state.receipt = saleRecord;
    await reloadLocal();
    renderAll();
    openReceiptSheet(saleRecord);

    sync.runSync().catch(() => {});
    completed = true;
    return true;
    } finally {
        saleSubmissionInFlight = false;
        if (completeButton && completeButton.isConnected) {
            completeButton.disabled = false;
            completeButton.removeAttribute('aria-busy');
            if (originalButtonHtml !== null) completeButton.innerHTML = originalButtonHtml;
        }
        if (slideInput && slideInput.isConnected) {
            slideInput.dataset.loading = '0';
            slideInput.disabled = false;
            if (!completed) slideInput.value = '0';
        }
        if (slideStatus && slideStatus.isConnected && !completed) {
            slideStatus.textContent = 'Slide to confirm';
        }
    }
}

/* ------------------------------------------------------------------ */
/* Receipt sheet                                                       */
/* ------------------------------------------------------------------ */

function openReceiptSheet(sale) {
    state.receipt = sale;
    state.receiptVoidReason = '';
    state.receiptVoidExpanded = false;
    state.receiptVoidError = null;
    openSheet({ name: 'receipt', html: receiptSheetHtml(sale) });
}

function receiptSheetHtml(sale) {
    const voided = isSaleVoided(sale);
    const syncStatus = sale.sync_status || 'pending';
    const synced = queue.isSyncedSale(sale);
    const displayRef = queue.saleDisplayReference(sale);
    const officialReceiptUrl = queue.receiptUrlForSale(sale);
    const syncLabel = voided ? 'Voided' : synced ? 'Synced' : syncStatus === 'needs_review' ? 'Needs Review' : 'Queued · Pending Slip';
    const syncClass = voided
        ? 'bg-red-100 text-red-700'
        : synced
            ? 'bg-emerald-100 text-emerald-700'
            : syncStatus === 'needs_review'
                ? 'bg-red-100 text-red-700'
                : 'bg-amber-100 text-amber-800';
    const company = state.settings?.company_name || config.settings?.company_name || 'Jade POS';
    const address = state.settings?.company_address || config.settings?.company_address || '';
    const phone = state.settings?.company_phone || config.settings?.company_phone || '';
    const footer = state.settings?.footer_text || config.settings?.footer_text || 'Thank you!';
    const showReceiptLogo = state.settings?.receipt_show_logo ?? config.settings?.receipt_show_logo ?? true;
    const companyLogo = posLogoSrc(state.settings?.company_logo || config.settings?.company_logo || '');

    const itemsHtml = (sale.items || []).map((item) => {
        if (item.is_misc) {
            return `
        <div class="flex justify-between gap-2" data-testid="receipt-misc-item">
            <div class="min-w-0">
                <div class="truncate font-semibold">${fmt.escapeHtml(item.name || item.note || 'Open Price Item')}</div>
                <div class="text-stone-500">Open Price / Misc</div>
            </div>
            <div class="shrink-0 tabular-nums">${money(item.sub_total ?? item.price)}</div>
        </div>
    `;
        }
        return `
        <div class="flex justify-between gap-2">
            <div class="min-w-0">
                <div class="truncate font-semibold">${fmt.escapeHtml(item.name)}</div>
                <div class="text-stone-500 tabular-nums">${fmt.formatQty(item.quantity)} ${fmt.escapeHtml(item.unit_short_name || '')} × ${money(item.price)}</div>
            </div>
            <div class="shrink-0 tabular-nums">${money(item.sub_total)}</div>
        </div>
    `;
    }).join('');

    const statutoryTypeRaw = String(sale.discount_type || '').toLowerCase();
    const statutoryType = ['sc', 'pwd', 'sc_pwd'].includes(statutoryTypeRaw) ? statutoryTypeRaw : null;
    const statutoryLabel = statutoryType === 'pwd' ? 'PWD' : statutoryType === 'sc_pwd' ? 'Senior/PWD' : 'Senior';
    const statutoryReduction = fmt.round2(Math.max(0, Number(sale.subtotal || 0) - Number(sale.total || 0)));

    return `
        <div class="flex items-center justify-between gap-2 mb-3">
            <div class="text-base font-bold">Receipt</div>
            <button type="button" data-action="sheet-close" data-testid="sheet-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>

        <div id="print-receipt" class="rounded-xl border border-dashed border-stone-300 bg-stone-50 p-3 font-mono text-xs text-stone-800 space-y-2" data-testid="receipt-card">
            <div class="text-center">
                ${showReceiptLogo && companyLogo ? `<img src="${fmt.escapeHtml(companyLogo)}" alt="" class="mx-auto mb-1 h-12 max-w-[140px] object-contain" onerror="this.style.display='none'" />` : ''}
                <div class="text-sm font-bold">${fmt.escapeHtml(company)}</div>
                ${address ? `<div class="text-[11px] text-stone-500">${fmt.escapeHtml(address)}</div>` : ''}
                ${phone ? `<div class="text-[11px] text-stone-500">${fmt.escapeHtml(phone)}</div>` : ''}
            </div>
            ${!synced && !voided ? `<div class="rounded-lg border border-amber-300 bg-amber-50 px-2 py-1 text-center text-[10px] font-bold text-amber-900" data-testid="pending-slip-banner">PENDING SLIP - NOT AN INVOICE</div>` : ''}
            <div class="border-t border-dashed border-stone-300 pt-2 space-y-0.5">
                ${synced
                    ? `<div class="flex justify-between"><span>SI #</span><span class="font-bold" data-testid="si-number">${fmt.escapeHtml(sale.server_invoice_number)}</span></div>`
                    : `<div class="flex justify-between"><span>Receipt</span><span class="font-bold" data-testid="receipt-number">${fmt.escapeHtml(sale.receipt_number)}</span></div>
                <div class="flex justify-between items-center gap-2"><span>Ref</span><span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900" data-testid="pending-slip-badge">Pending Slip · ${fmt.escapeHtml(displayRef.shortRef)}</span></div>`}
                <div class="flex justify-between"><span>Date</span><span>${fmt.escapeHtml(fmt.formatDateTime(sale.created_at))}</span></div>
                ${sale.customer_name && sale.customer_name !== 'N/A' && sale.customer_name !== 'Walk-in' ? `<div class="flex justify-between gap-2"><span>Customer</span><span class="font-semibold text-right break-words" data-testid="receipt-customer">${fmt.escapeHtml(sale.customer_name)}</span></div>` : ''}
                <div class="flex justify-between items-center gap-2">
                    <span>Sync</span>
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold ${syncClass}" data-testid="receipt-sync-pill" data-sync-status="${fmt.escapeHtml(syncStatus)}">${syncLabel}</span>
                </div>
                <div class="break-all text-[10px] text-stone-500" data-testid="receipt-uuid">${fmt.escapeHtml(sale.client_uuid)}</div>
                ${sale.server_reference ? `<div class="flex justify-between"><span>Server ref</span><span>${fmt.escapeHtml(sale.server_reference)}</span></div>` : ''}
            </div>
            <div class="border-t border-dashed border-stone-300 pt-2 space-y-1.5">${itemsHtml}</div>
            <div class="border-t border-dashed border-stone-300 pt-2 space-y-0.5 tabular-nums">
                ${statutoryType
                    ? `<div class="flex justify-between"><span>Subtotal</span><span>${money(sale.subtotal)}</span></div>
                <div class="flex justify-between"><span>${statutoryLabel} discount</span><span data-testid="receipt-discount">-${money(statutoryReduction)}</span></div>
                <div class="flex justify-between"><span>VAT</span><span>${money(sale.vat_amount ?? sale.tax_amount ?? 0)}</span></div>`
                    : `<div class="flex justify-between"><span>Subtotal</span><span>${money(sale.subtotal)}</span></div>
                <div class="flex justify-between"><span>Discount (${Number(sale.discount_percentage || 0)}%)</span><span>-${money(sale.discount_amount)}</span></div>
                <div class="flex justify-between"><span>Tax (${Number(sale.tax_percentage || 0)}%)</span><span>${money(sale.tax_amount)}</span></div>`}
                <div class="flex justify-between text-sm font-bold"><span>Total</span><span data-testid="receipt-total">${money(sale.total)}</span></div>
                ${(sale.payments && sale.payments.length > 0)
                    ? sale.payments.map((payment) => `<div class="flex justify-between"><span>${fmt.escapeHtml(payment.label || paymentMethodLabel(payment.method))}</span><span>${money(payment.amount)}</span></div>`).join('')
                    : (Number(sale.paid || 0) > 0
                        ? `<div class="flex justify-between"><span>${fmt.escapeHtml(paymentMethodLabel(sale.payment_method || 'Cash'))}</span><span>${money(sale.paid)}</span></div>`
                        : '')}
                ${Number(sale.due || 0) > 0 ? `<div class="flex justify-between"><span>Utang / Due</span><span data-testid="receipt-due">${money(sale.due)}</span></div>` : ''}
                <div class="flex justify-between font-bold"><span>Change</span><span data-testid="receipt-change">${money(sale.change)}</span></div>
            </div>
            ${statutoryType ? `<div class="border-t border-dashed border-stone-300 pt-2 space-y-0.5" data-testid="receipt-statutory-details">
                <div class="flex justify-between gap-2"><span>${statutoryLabel} beneficiary</span><span class="font-semibold text-right break-words" data-testid="receipt-beneficiary-name">${fmt.escapeHtml(sale.beneficiary_name || '')}</span></div>
                <div class="flex justify-between gap-2"><span>OSCA/PWD ID</span><span class="font-semibold text-right break-all" data-testid="receipt-beneficiary-id">${fmt.escapeHtml(sale.beneficiary_id_no || '')}</span></div>
                <div class="flex justify-between gap-2"><span>Signature</span><span>______________</span></div>
            </div>` : ''}
            <div class="border-t border-dashed border-stone-300 pt-2 text-center text-[11px] text-stone-500">${fmt.escapeHtml(footer)}</div>
        </div>

        ${voided
            ? `<div class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-xs font-semibold text-red-700" data-testid="receipt-voided">Sale voided${sale.void_reason ? ` · ${fmt.escapeHtml(sale.void_reason)}` : ''}</div>`
            : state.canVoidSales
                ? state.receiptVoidExpanded
                    ? `<div class="mt-3 rounded-xl border border-red-200 bg-red-50 p-2.5 space-y-2" data-testid="receipt-void-section">
                    <div class="text-[11px] font-semibold text-red-700">Void this sale? Stock, payments, and utang reverse.</div>
                    <input type="text" data-input="receipt-void-reason" data-testid="receipt-void-reason" class="pos-input" maxlength="1000" placeholder="Reason for void" value="${fmt.escapeHtml(state.receiptVoidReason || '')}">
                    ${state.receiptVoidError ? `<div class="text-xs font-semibold text-red-700" data-testid="receipt-void-error">${fmt.escapeHtml(state.receiptVoidError)}</div>` : ''}
                    <button type="button" data-action="receipt-void" data-testid="receipt-void" class="pos-btn-secondary h-12 w-full text-sm text-red-700">Void Sale</button>
                </div>`
                    : `<button type="button" data-action="receipt-void-open" data-testid="receipt-void-open" class="pos-btn-secondary mt-3 h-12 w-full text-sm text-red-700">Void sale</button>`
                : `<div class="mt-3 text-[11px] text-stone-500" data-testid="receipt-void-restricted">Void requires delete sales permission.</div>`}

        <div class="mt-3 grid grid-cols-2 gap-2">
            ${officialReceiptUrl ? `<a href="${fmt.escapeHtml(officialReceiptUrl)}" target="_blank" rel="noopener" data-testid="official-receipt-link" class="pos-btn-secondary col-span-2 h-12 text-sm flex items-center justify-center">Official Receipt / Reprint</a>` : ''}
            <button type="button" data-action="receipt-print-browser" data-testid="receipt-print-browser" class="pos-btn-primary h-14 text-sm">Print</button>
            <button type="button" data-action="receipt-print" data-testid="receipt-print" class="pos-btn-secondary h-14 text-sm">Share / Copy</button>
            <button type="button" data-action="receipt-new-sale" data-testid="receipt-new-sale" class="pos-btn-primary col-span-2 h-14 text-sm">New Sale</button>
        </div>
    `;
}

async function refreshReceipt() {
    if (!state.receipt) return;
    const fresh = await db.sales.get(state.receipt.client_uuid);
    if (!fresh) return;
    state.receipt = fresh;
    if (sheets.getActiveName() === 'receipt') {
        sheets.update(receiptSheetHtml(fresh));
    }
}

function fitReceiptPrintPage() {
    const receipt = document.getElementById('print-receipt');
    const style = document.getElementById('receipt-print-page-size');

    if (!receipt) {
        if (style) style.textContent = '';
        return;
    }

    const clone = receipt.cloneNode(true);
    clone.removeAttribute('id');
    clone.style.cssText = 'display:block!important;position:fixed!important;left:-10000px!important;top:0!important;width:72mm!important;max-width:none!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:#fff!important;color:#000!important;box-shadow:none!important;font-family:"DejaVu Sans Mono",ui-monospace,monospace!important;font-size:11px!important;line-height:1.35!important;visibility:hidden!important;';
    clone.querySelectorAll('.truncate').forEach((el) => {
        el.style.overflow = 'visible';
        el.style.whiteSpace = 'normal';
        el.style.textOverflow = 'clip';
    });
    document.body.appendChild(clone);
    const heightPx = clone.getBoundingClientRect().height;
    clone.remove();

    const pageHeightMm = Math.max(50, Math.ceil((heightPx * 25.4 / 96) + 10));
    const pageStyle = style || document.createElement('style');
    if (!style) {
        pageStyle.id = 'receipt-print-page-size';
        document.head.appendChild(pageStyle);
    }
    pageStyle.textContent = `@media print { @page { size: 80mm ${pageHeightMm}mm; margin: 4mm; } }`;
}

function fitShiftReadingPrintPage() {
    const reading = document.getElementById('print-shift-reading');
    const style = document.getElementById('shift-reading-print-page-size');

    if (!reading) {
        if (style) style.textContent = '';
        return;
    }

    const clone = reading.cloneNode(true);
    clone.removeAttribute('id');
    clone.style.cssText = 'display:block!important;position:fixed!important;left:-10000px!important;top:0!important;width:72mm!important;max-width:none!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:#fff!important;color:#000!important;box-shadow:none!important;font-family:"DejaVu Sans Mono",ui-monospace,monospace!important;font-size:11px!important;line-height:1.35!important;visibility:hidden!important;';
    clone.querySelectorAll('.truncate').forEach((el) => {
        el.style.overflow = 'visible';
        el.style.whiteSpace = 'normal';
        el.style.textOverflow = 'clip';
    });
    document.body.appendChild(clone);
    const heightPx = clone.getBoundingClientRect().height;
    clone.remove();

    const pageHeightMm = Math.max(50, Math.ceil((heightPx * 25.4 / 96) + 10));
    const pageStyle = style || document.createElement('style');
    if (!style) {
        pageStyle.id = 'shift-reading-print-page-size';
        document.head.appendChild(pageStyle);
    }
    pageStyle.textContent = `@media print { @page { size: 80mm ${pageHeightMm}mm; margin: 4mm; } }`;
}

function receiptText(sale) {
    const statutoryTypeRaw = String(sale.discount_type || '').toLowerCase();
    const statutoryType = ['sc', 'pwd', 'sc_pwd'].includes(statutoryTypeRaw) ? statutoryTypeRaw : null;
    const statutoryLabel = statutoryType === 'pwd' ? 'PWD' : statutoryType === 'sc_pwd' ? 'Senior/PWD' : 'Senior';
    const statutoryReduction = fmt.round2(Math.max(0, Number(sale.subtotal || 0) - Number(sale.total || 0)));
    const lines = [
        state.settings?.company_name || 'Jade POS',
        `Receipt: ${sale.receipt_number}`,
        `Date: ${fmt.formatDateTime(sale.created_at)}`,
        ...(sale.customer_name && sale.customer_name !== 'N/A' && sale.customer_name !== 'Walk-in' ? [`Customer: ${sale.customer_name}`] : []),
        `UUID: ${sale.client_uuid}`,
        '---',
        ...(sale.items || []).map((i) => (i.is_misc
            ? `${i.name || i.note || 'Open Price Item'} [Open Price / Misc] = ${money(i.sub_total ?? i.price)}`
            : `${i.name} ${fmt.formatQty(i.quantity)}${i.unit_short_name || ''} x ${money(i.price)} = ${money(i.sub_total)}`)),
        '---',
        ...(statutoryType ? [
            `Subtotal: ${money(sale.subtotal)}`,
            `${statutoryLabel} discount: -${money(statutoryReduction)}`,
            ...(Number(sale.vat_amount || 0) > 0 ? [`VAT: ${money(sale.vat_amount)}`] : []),
            `${statutoryLabel} beneficiary: ${sale.beneficiary_name || ''}`,
            `OSCA/PWD ID: ${sale.beneficiary_id_no || ''}`,
        ] : []),
        `Total: ${money(sale.total)}`,
        ...((sale.payments && sale.payments.length > 0)
            ? sale.payments.map((p) => `${p.label || paymentMethodLabel(p.method)}: ${money(p.amount)}`)
            : (Number(sale.paid || 0) > 0 ? [`${paymentMethodLabel(sale.payment_method || 'Cash')}: ${money(sale.paid)}`] : [])),
        ...(Number(sale.due || 0) > 0 ? [`Utang / Due: ${money(sale.due)}`] : []),
        `Change: ${money(sale.change)}`,
    ];
    return lines.join('\n');
}

async function printReceipt() {
    const sale = state.receipt;
    if (!sale) return;
    const text = receiptText(sale);
    if (navigator.share) {
        try {
            await navigator.share({ title: `Receipt ${sale.receipt_number}`, text });
            return;
        } catch {
            // User cancelled share; fall through.
        }
    }
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
            showToast('Receipt copied to clipboard.');
            return;
        }
    } catch {
        // Clipboard unavailable.
    }
    fitReceiptPrintPage();
    window.print();
}

/* ------------------------------------------------------------------ */
/* Search / Numpad sheet                                               */
/* ------------------------------------------------------------------ */

function focusSearchInput() {
    document.querySelector('[data-input="search"]')?.focus({ preventScroll: true });
}

function openSearchSheet() {
    state.searchQuery = '';
    openSheet({ name: 'search', html: searchSheetHtml() });
    focusSearchInput();
}

function searchResultProducts() {
    const q = state.searchQuery.trim().toLowerCase();
    return state.products
        .filter((p) => !q || p.name.toLowerCase().includes(q) || (p.code || '').toLowerCase().includes(q))
        .slice(0, 30);
}

function isSimpleProduct(product) {
    return productUnitOptions(product).length === 1
        && !pricing.resolveProductUnit(product, state.units).allow_decimal;
}

async function addSearchProduct(product) {
    if (!product) return;
    if (!isSimpleProduct(product)) {
        openItemSheet({ productId: product.id });
        return;
    }
    try {
        await addProductQtyOne(product);
        if (sheets.getActiveName() === 'search') focusSearchInput();
    } catch (err) {
        feedback('error');
        showToast(err?.message || 'Could not add product.', 'error');
    }
}

function searchResultsHtml() {
    const results = searchResultProducts();

    if (results.length === 0) {
        return `<div class="py-6 text-center text-sm text-stone-500" data-testid="search-empty">No products found.</div>`;
    }

    const mode = tabPricingMode(activeTab());
    return results.map((p) => {
        const info = pricing.resolveProductUnit(p, state.units);
        const price = pricing.calculate(p, 1, 0, 'fixed', info, null, mode).price;
        return `<button type="button" data-action="product-add" data-product-id="${fmt.escapeHtml(p.id)}" data-testid="product-option-${fmt.escapeHtml(p.code || p.id)}" class="pos-card w-full p-2 min-h-[48px] flex items-center justify-between gap-2 text-left active:bg-stone-100">
            <div class="flex items-center gap-2 min-w-0">
                ${productImageHtml(p)}
                <div class="min-w-0">
                    <div class="text-sm font-semibold truncate">${fmt.escapeHtml(p.name)}</div>
                    <div class="text-xs text-stone-500 tabular-nums">${fmt.escapeHtml(p.code)} · Stock ${fmt.formatQty(p.quantity)} ${fmt.escapeHtml(p.unit)}</div>
                </div>
            </div>
            <div class="shrink-0 text-sm font-bold tabular-nums">${money(price)}</div>
        </button>`;
    }).join('');
}

function searchSheetHtml() {
    const keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9', 'clear', '0', 'backspace'];
    return `
        <div class="flex items-center justify-between gap-2 mb-3">
            <div class="text-base font-bold">Search / Numpad</div>
            <button type="button" data-action="sheet-close" data-testid="sheet-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>
        <input type="text" data-input="search" data-testid="search-input" value="${fmt.escapeHtml(state.searchQuery)}" class="pos-input" placeholder="Search name or code" autocomplete="off" enterkeyhint="search">
        <button type="button" data-action="open-misc" data-testid="search-open-misc" class="pos-btn-secondary w-full h-12 mt-2 text-xs">Open Price / Misc Item (no stock)</button>
        <div class="mt-2 max-h-56 overflow-y-auto overscroll-contain space-y-2" data-testid="search-results">${searchResultsHtml()}</div>
        <div class="mt-3 grid grid-cols-3 gap-2" data-testid="search-keypad">
            ${keys.map((key) => {
                const label = key === 'backspace' ? '⌫' : key === 'clear' ? 'C' : key;
                return `<button type="button" data-action="keypad" data-target="search" data-key="${key}" data-testid="keypad-search-${key}" class="pos-key">${label}</button>`;
            }).join('')}
        </div>
    `;
}

function renderSearchResults() {
    const el = document.querySelector('[data-testid="search-results"]');
    if (el) el.innerHTML = searchResultsHtml();
}

/* ------------------------------------------------------------------ */
/* Backup & Data sheet                                                 */
/* ------------------------------------------------------------------ */

function openBackupSheet() {
    state.importPreview = null;
    state.importError = null;
    openSheet({ name: 'backup', html: backupSheetHtml() });
    refreshStorageInfo();
}

function backupSheetHtml() {
    const storage = state.storage;
    const preview = state.importPreview;
    const error = state.importError;

    const previewHtml = preview ? `
        <div class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3" data-testid="backup-preview">
            <div class="text-sm font-bold text-emerald-800">Backup is valid</div>
            <div class="text-xs text-emerald-700 break-all">${fmt.escapeHtml(preview.filename || 'backup.json')}</div>
            <div class="mt-2 grid grid-cols-2 gap-1 text-xs tabular-nums text-emerald-900">
                <div>Products: <span class="font-bold" data-testid="preview-products">${preview.counts.products}</span></div>
                <div>Units: <span class="font-bold" data-testid="preview-units">${preview.counts.units}</span></div>
                <div>Settings: <span class="font-bold" data-testid="preview-settings">${preview.counts.settings}</span></div>
                <div>Sales: <span class="font-bold" data-testid="preview-sales">${preview.counts.sales}</span></div>
                <div>Queue: <span class="font-bold" data-testid="preview-queue">${preview.counts.sync_queue}</span></div>
            </div>
            <div class="mt-3 space-y-2">
                <button type="button" data-action="backup-merge" data-testid="backup-merge" class="pos-btn-secondary w-full text-sm">Merge (skip existing UUIDs)</button>
                <button type="button" data-action="backup-replace" data-testid="backup-replace" class="pos-btn-primary w-full text-sm">Replace All</button>
                <button type="button" data-action="backup-cancel-import" data-testid="backup-cancel-import" class="pos-btn-ghost w-full text-sm">Cancel</button>
            </div>
            <div class="mt-2 text-[11px] text-emerald-700">Replace All downloads a safety snapshot first.</div>
        </div>
    ` : '';

    return `
        <div class="flex items-center justify-between gap-2 mb-3">
            <div class="text-base font-bold">Backup &amp; Data</div>
            <button type="button" data-action="sheet-close" data-testid="sheet-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>

        <div class="rounded-xl bg-stone-100 p-3 text-xs text-stone-600 space-y-1" data-testid="storage-info">
            <div class="font-semibold text-stone-800">Local storage</div>
            <div class="tabular-nums">${storage.usageMb.toFixed(2)} MB used${storage.quotaMb ? ` of ${storage.quotaMb.toFixed(0)} MB` : ''}</div>
            <div>${storage.persisted ? 'Persistent storage granted' : 'Persistent storage not granted'}</div>
        </div>

        <div class="mt-3 space-y-2">
            <button type="button" data-action="backup-export" data-testid="backup-export" class="pos-btn-primary w-full text-sm">Export Full Backup</button>
            <input type="file" accept="application/json,.json" data-input="backup-file" data-testid="backup-import-input" class="hidden">
            <button type="button" data-action="backup-import-trigger" data-testid="backup-import-trigger" class="pos-btn-secondary w-full text-sm">Import Backup</button>
            <button type="button" data-action="sales-csv" data-testid="sales-csv" class="pos-btn-secondary w-full text-sm">Today's Sales CSV</button>
        </div>

        ${error ? `<div class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-xs font-semibold text-red-700" data-testid="backup-error">${fmt.escapeHtml(error)}</div>` : ''}
        ${previewHtml}

        <div class="mt-3 text-[11px] text-stone-500">Backups include products, units, settings, sales and the unsynced queue. Auth tokens are never included.</div>
    `;
}

async function refreshStorageInfo() {
    try {
        const estimate = navigator.storage?.estimate ? await navigator.storage.estimate() : null;
        const persisted = navigator.storage?.persisted ? await navigator.storage.persisted() : false;
        state.storage = {
            usageMb: (estimate?.usage || 0) / 1048576,
            quotaMb: (estimate?.quota || 0) / 1048576,
            persisted: Boolean(persisted),
        };
    } catch {
        // Storage estimate is best-effort.
    }
    if (sheets.getActiveName() === 'backup') {
        sheets.update(backupSheetHtml());
    }
}

async function exportBackup() {
    const data = await backup.buildBackup(db);
    fmt.downloadBlob(backup.backupFilename(), JSON.stringify(data, null, 2));
    showToast('Full backup exported.');
}

async function handleBackupFile(file) {
    if (!file) return;
    try {
        const text = await file.text();
        const data = JSON.parse(text);
        const validation = backup.validateBackup(data);
        if (!validation.ok) {
            state.importError = validation.error;
            state.importPreview = null;
        } else {
            state.importPreview = { data, counts: validation.counts, filename: file.name };
            state.importError = null;
        }
    } catch (err) {
        state.importError = `Could not read backup file: ${err.message}`;
        state.importPreview = null;
    }
    if (sheets.getActiveName() === 'backup') {
        sheets.update(backupSheetHtml());
    }
}

async function applyImport(mode) {
    if (!state.importPreview) return;
    try {
        await backup.importBackup(db, state.importPreview.data, mode);
        state.importPreview = null;
        state.importError = null;
        await reloadLocal();
        renderAll();
        showToast(mode === 'replace' ? 'Backup restored (Replace All).' : 'Backup merged.');
        if (sheets.getActiveName() === 'backup') sheets.update(backupSheetHtml());
        sync.runSync().catch(() => {});
    } catch (err) {
        state.importError = err.message;
        if (sheets.getActiveName() === 'backup') sheets.update(backupSheetHtml());
    }
}

/* ------------------------------------------------------------------ */
/* Sync Queue sheet                                                    */
/* ------------------------------------------------------------------ */

async function openQueueSheet() {
    await refreshQueueSheet();
    openSheet({ name: 'queue', html: queueSheetHtml() });
}

function queueSheetHtml() {
    const salesByUuid = Object.fromEntries(state.sales.map((s) => [s.client_uuid, s]));
    const entries = state.queue;

    const rows = entries.length === 0
        ? `<div class="py-6 text-center text-sm text-stone-500" data-testid="queue-empty">Queue is empty. All sales are synced.</div>`
        : entries.map((entry) => {
            const sale = salesByUuid[entry.client_uuid];
            const review = entry.status === 'needs_review';
            const displayRef = queue.saleDisplayReference(sale || entry);
            const pending = displayRef.pending;
            const shortRef = displayRef.shortRef;
            const statusLabel = pending ? displayRef.label : 'Synced';
            return `<div class="pos-card p-3" data-testid="queue-item" data-uuid="${fmt.escapeHtml(entry.client_uuid)}" data-client-temp-ref="${fmt.escapeHtml(entry.client_temp_ref || sale?.client_temp_ref || '')}">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold ${pending ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'}" data-testid="pending-slip-badge">${fmt.escapeHtml(statusLabel)}${shortRef ? ` · ${fmt.escapeHtml(shortRef)}` : ''}</span>
                            <span class="text-sm font-semibold tabular-nums" data-testid="queue-reference">${fmt.escapeHtml(shortRef || sale?.server_invoice_number || entry.client_uuid.slice(0, 8))}</span>
                        </div>
                        ${sale?.receipt_number ? `<div class="mt-0.5 text-[11px] text-stone-500 tabular-nums">${fmt.escapeHtml(sale.receipt_number)}</div>` : ''}
                    </div>
                    <span class="rounded-full px-2 py-0.5 text-[10px] font-bold shrink-0 ${review ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800'}" data-testid="queue-status">${review ? 'Needs Review' : 'Queued'}</span>
                </div>
                <div class="mt-1 text-xs text-stone-500 tabular-nums">${sale ? money(sale.total) : ''} · attempts ${entry.attempts || 0} · retries ${sale?.retry_count || 0}</div>
                ${entry.last_error ? `<div class="mt-1 text-xs text-red-600">${fmt.escapeHtml(entry.last_error)}</div>` : ''}
                ${review ? `<div class="mt-2 grid grid-cols-2 gap-2">
                    <button type="button" data-action="queue-retry" data-uuid="${fmt.escapeHtml(entry.client_uuid)}" data-testid="queue-retry" class="pos-btn-secondary text-xs">Retry</button>
                    <button type="button" data-action="queue-dismiss" data-uuid="${fmt.escapeHtml(entry.client_uuid)}" data-testid="queue-dismiss" class="pos-btn-secondary text-xs text-red-600">Dismiss</button>
                </div>` : entry.last_error ? `<button type="button" data-action="queue-retry" data-uuid="${fmt.escapeHtml(entry.client_uuid)}" data-testid="queue-retry" class="pos-btn-secondary w-full mt-2 text-xs">Retry</button>` : ''}
                ${sale ? `<button type="button" data-action="queue-preview" data-uuid="${fmt.escapeHtml(entry.client_uuid)}" data-testid="queue-preview" class="pos-btn-secondary w-full mt-2 text-xs">Preview Draft Slip</button>` : ''}
            </div>`;
        }).join('');

    return `
        <div class="flex items-center justify-between gap-2 mb-2">
            <div class="min-w-0">
                <div class="text-base font-bold">Sync Queue</div>
                <div class="text-[11px] text-stone-500" data-testid="queue-summary">${state.sync.online ? 'Online' : 'Offline'} · ${entries.length} queued${state.sync.needsReview ? ` · ${state.sync.needsReview} needs review` : ''}</div>
            </div>
            <button type="button" data-action="sheet-close" data-testid="sheet-close" class="pos-btn-ghost w-12 px-0 text-xl shrink-0" aria-label="Close">✕</button>
        </div>
        <div id="sync-queue-drawer" data-testid="sync-queue-drawer" class="space-y-2 max-h-[46dvh] overflow-y-auto overscroll-contain pr-0.5" data-queue-list>
            <div data-testid="queue-list" class="space-y-2">${rows}</div>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-2">
            <button type="button" data-action="queue-sync-now" data-testid="queue-sync-now" class="pos-btn-primary text-sm">Sync Now</button>
            <button type="button" data-action="queue-export-csv" data-testid="queue-export-csv" class="pos-btn-secondary text-sm">Export CSV</button>
        </div>
    `;
}

async function refreshQueueSheet() {
    state.queue = await db.sync_queue.orderBy('created_at').toArray();
    state.sales = await db.sales.orderBy('created_at').reverse().toArray();
    if (sheets.getActiveName() === 'queue') {
        sheets.update(queueSheetHtml());
    }
    renderDock();
}

async function retryQueueEntry(clientUuid) {
    const entry = await db.sync_queue.get(clientUuid);
    if (!entry || (entry.status !== 'needs_review' && !entry.last_error)) return;
    const sale = await db.sales.get(clientUuid);
    const nowIso = new Date().toISOString();

    await db.transaction('rw', db.sync_queue, db.sales, db.products, async () => {
        if (sale?.stock_released) {
            await adjustLocalStockForSale(sale, -1, nowIso);
        }
        await db.sync_queue.update(clientUuid, {
            status: 'pending',
            attempts: 0,
            next_attempt_at: 0,
            last_error: null,
            updated_at: nowIso,
        });
        await db.sales.update(clientUuid, { sync_status: 'pending', error: null, stock_released: false });
    });

    await reloadLocal();
    renderAll();
    await sync.runSync();
    await refreshQueueSheet();
}

async function dismissQueueEntry(clientUuid) {
    const entry = await db.sync_queue.get(clientUuid);
    if (!entry || entry.status !== 'needs_review') return;
    const sale = await db.sales.get(clientUuid);
    const nowIso = new Date().toISOString();

    await db.transaction('rw', db.sync_queue, db.sales, db.products, async () => {
        if (sale && !sale.stock_released) {
            await adjustLocalStockForSale(sale, 1, nowIso);
        }
        await db.sync_queue.delete(clientUuid);
        await db.sales.update(clientUuid, { sync_status: 'dismissed', error: null, stock_released: true });
    });

    await reloadLocal();
    renderAll();
    await sync.runSync();
    await refreshQueueSheet();
    showToast('Sale dismissed from the sync queue.');
}

/* ------------------------------------------------------------------ */
/* Scanner handling                                                    */
/* ------------------------------------------------------------------ */

function findProductByCode(code) {
    const q = String(code || '').trim().toLowerCase();
    if (!q) return null;
    return state.products.find((p) => (p.code || '').toLowerCase() === q || (p.barcode || '').toLowerCase() === q) || null;
}

async function addProductToCart(product, { unitId = null, quantity = 1 } = {}) {
    const tab = activeTab();
    if (!tab) return;
    const unitInfo = pricing.resolveProductUnit(product, state.units, unitId, null);
    const qty = pricing.normalizeQuantity(quantity, unitInfo);
    const items = [...(tab.items || [])];
    items.push({
        lineId: fmt.uuid(),
        product_id: product.id,
        unit_id: unitInfo.unit_id,
        unit_short_name: unitInfo.unit_short_name,
        quantity: qty,
        discount: 0,
        discount_type: 'fixed',
    });
    await saveTabItems(tab.id, items);
    renderAll();
    return { product, unitInfo };
}

async function addProductQtyOne(product) {
    const { unitInfo } = await addProductToCart(product, { quantity: 1 });
    feedback('item_added');
    const calc = pricing.calculate(product, 1, 0, 'fixed', unitInfo, null, tabPricingMode(activeTab()));
    showToast(`${product.name} · ${unitInfo.unit_short_name} · ${money(calc.price)}`);
}

async function handleScanCode(code) {
    const value = String(code || '').trim();
    if (!value) return;
    try {
        const product = findProductByCode(value);
        if (!product) throw new Error(`No product for code ${value}`);
        await addProductQtyOne(product);
    } catch (err) {
        feedback('error');
        showToast(err?.message || 'Scan failed.', 'error');
    }
}

/* ------------------------------------------------------------------ */
/* Keypad                                                              */
/* ------------------------------------------------------------------ */

function isTypingTarget(target) {
    if (!target || !(target instanceof Element)) return false;
    if (target.isContentEditable) return true;
    return ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
}

function handleKeyboardWedge(event) {
    if (sheets.getActiveName() || state.scannerOpen || isTypingTarget(event.target)) {
        wedgeBuffer = '';
        return false;
    }
    if (event.ctrlKey || event.metaKey || event.altKey) return false;
    const now = Date.now();
    const key = event.key;
    if (key === 'Enter') {
        const code = wedgeBuffer.trim();
        const rapid = now - wedgeTypedAt <= 150;
        wedgeBuffer = '';
        if (code.length < 3 || !rapid) return false;
        event.preventDefault();
        if (code === wedgeLastCode && now - wedgeLastCodeAt < scanner.cooldownMs) return true;
        wedgeLastCode = code;
        wedgeLastCodeAt = now;
        handleScanCode(code);
        return true;
    }
    if (key.length !== 1 || event.repeat) return false;
    if (now - wedgeTypedAt > 120) wedgeBuffer = '';
    wedgeBuffer = (wedgeBuffer + key).slice(-64);
    wedgeTypedAt = now;
    return false;
}

function applyKey(current, key, allowDecimal) {
    let s = String(current ?? '');
    if (key === 'backspace') return s.slice(0, -1);
    if (key === 'clear') return '';
    if (key === '.') {
        if (!allowDecimal || s.includes('.')) return s;
        return s === '' ? '0.' : `${s}.`;
    }
    if (s === '0') s = '';
    if (s.length >= 9) return s;
    return s + key;
}

function handleKeypad(target, key) {
    if (target === 'item' && state.itemDraft) {
        const product = productById(state.itemDraft.productId);
        if (!product) return;
        const unitInfo = pricing.resolveProductUnit(product, state.units, state.itemDraft.unitId, null);
        state.itemDraft.quantityStr = applyKey(state.itemDraft.quantityStr, key, unitInfo.allow_decimal);
        state.itemDraft.error = null;
        sheets.update(itemSheetHtml());
    } else if (target === 'checkout') {
        if (state.checkout.splitMode) {
            ensureSplitRows();
            const index = state.checkout.activePaymentIndex;
            state.checkout.payments[index].amountStr = applyKey(state.checkout.payments[index].amountStr, key, true);
        } else {
            state.checkout.paidStr = applyKey(state.checkout.paidStr, key, true);
        }
        state.checkout.reviewing = false;
        sheets.update(checkoutSheetHtml());
    } else if (target === 'search') {
        if (key === 'backspace') state.searchQuery = state.searchQuery.slice(0, -1);
        else if (key === 'clear') state.searchQuery = '';
        else state.searchQuery += key;
        sheets.update(searchSheetHtml());
    }
}

/* ------------------------------------------------------------------ */
/* Service worker + update banner                                      */
/* ------------------------------------------------------------------ */

function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) return;

    const start = async () => {
        if (!navigator.onLine) return;
        try {
            const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            window.__JADE_POS_SW_REG__ = reg;
            reg.update().catch(() => {});

            const showBanner = (worker) => {
                if (!worker || !navigator.serviceWorker.controller) return;
                const banner = document.getElementById('update-banner');
                if (!banner) return;
                banner.classList.remove('hidden');
                banner.classList.add('flex');
                banner.innerHTML = `<span>New version available.</span><button type="button" data-action="sw-update" data-testid="sw-update" class="pos-btn bg-stone-900 text-white px-3 text-xs h-10 min-h-0">Update</button>`;
            };

            if (reg.waiting) showBanner(reg.waiting);
            reg.addEventListener('updatefound', () => {
                const worker = reg.installing;
                if (!worker) return;
                worker.addEventListener('statechange', () => {
                    if (worker.state === 'installed' && navigator.serviceWorker.controller) {
                        showBanner(worker);
                    }
                });
            });

            const hadController = Boolean(navigator.serviceWorker.controller);
            let refreshing = false;
            navigator.serviceWorker.addEventListener('controllerchange', () => {
                if (!hadController) return;
                if (refreshing) return;
                refreshing = true;
                window.location.reload();
            });
        } catch (err) {
            console.warn('Service worker registration failed', err);
        }
    };

    if (document.readyState === 'complete') {
        start();
    } else {
        window.addEventListener('load', start, { once: true });
    }
}

/* ------------------------------------------------------------------ */
/* Event wiring                                                        */
/* ------------------------------------------------------------------ */

async function handleAction(target) {
    const action = target.dataset.action;
    const tab = activeTab();

    switch (action) {
        case 'tab-select': {
            state.activeTabId = target.dataset.tabId;
            resetCheckout();
            renderAll();
            break;
        }
        case 'tab-add': {
            const existingEmpty = state.tabs
                .filter((t) => !t.held && !(t.items || []).length)
                .sort((a, b) => String(a.created_at).localeCompare(String(b.created_at)))[0];
            if (existingEmpty) {
                state.activeTabId = existingEmpty.id;
                resetCheckout();
                renderAll();
                break;
            }
            const newTab = makeEmptyTab(nextTabNumber(), tab?.mode || 'B2C');
            await db.carts.put(newTab);
            await reloadLocal();
            state.activeTabId = newTab.id;
            renderAll();
            break;
        }
        case 'mode-set': {
            if (!tab) break;
            await db.carts.update(tab.id, { mode: target.dataset.mode, updated_at: new Date().toISOString() });
            await reloadLocal();
            renderAll();
            break;
        }
        case 'scanner-toggle': {
            state.scannerOpen = !state.scannerOpen;
            if (!state.scannerOpen) scanner.stop();
            renderScanner();
            if (state.scannerOpen) startScannerPreview();
            break;
        }
        case 'scanner-close': {
            state.scannerOpen = false;
            scanner.stop();
            renderScanner();
            break;
        }
        case 'scanner-face': {
            const video = document.getElementById('scanner-video');
            await scanner.toggleFacing(video);
            break;
        }
        case 'open-shift':
            await openShiftSheet();
            break;
        case 'shift-retry':
            await loadShiftPreview();
            break;
        case 'shift-open-queue':
            sheets.close();
            state.shift = null;
            await openQueueSheet();
            break;
        case 'shift-clear-counts':
            if (state.shift) {
                state.shift.counts = {};
                state.shift.error = null;
                updateShiftSheet();
            }
            break;
        case 'shift-generate-x':
            await submitShiftReading('x');
            break;
        case 'shift-close-z':
            requestShiftCloseConfirm();
            break;
        case 'shift-cancel-z':
            if (state.shift) {
                state.shift.confirmZ = false;
                state.shift.error = null;
                updateShiftSheet();
            }
            break;
        case 'shift-confirm-z':
            await submitShiftReading('z');
            break;
        case 'shift-new-count':
            await shiftNewCount();
            break;
        case 'shift-print':
            fitShiftReadingPrintPage();
            window.print();
            break;
        case 'open-search':
            openSearchSheet();
            break;
        case 'open-misc':
            openMiscSheet();
            break;
        case 'open-backup':
            openBackupSheet();
            break;
        case 'open-queue':
            await openQueueSheet();
            break;
        case 'open-preferences':
            openPreferencesSheet();
            break;
        case 'pref-toggle': {
            const pref = target.dataset.pref;
            if (pref !== 'soundEnabled' && pref !== 'hapticsEnabled') break;
            updatePreferences({ [pref]: !preferences[pref] });
            if (pref === 'soundEnabled' && preferences.soundEnabled) audio.play('item_added');
            break;
        }
        case 'pref-set': {
            const pref = target.dataset.pref;
            const value = target.dataset.value;
            if (!pref || !value) break;
            updatePreferences({ [pref]: value });
            if (pref === 'volume') audio.play('item_added');
            break;
        }
        case 'pref-test-sound': {
            if (!audio.test()) showToast('Audio is not available on this device.', 'error');
            break;
        }
        case 'wake-toggle': {
            await toggleWakeLock();
            break;
        }
        case 'open-checkout':
            openCheckoutSheet();
            break;
        case 'customer-open':
            await refreshCustomersFromDb();
            state.checkout.customerPickerOpen = true;
            state.checkout.customerQuery = '';
            state.checkout.customerError = null;
            sheets.update(checkoutSheetHtml());
            break;
        case 'customer-close':
            state.checkout.customerPickerOpen = false;
            state.checkout.customerQuery = '';
            sheets.update(checkoutSheetHtml());
            break;
        case 'customer-clear':
            state.checkout.customerId = null;
            state.checkout.customerName = '';
            state.checkout.customerPickerOpen = false;
            state.checkout.customerQuery = '';
            sheets.update(checkoutSheetHtml());
            break;
        case 'customer-select': {
            const customer = state.customers.find((row) => String(row.id) === String(target.dataset.id));
            if (!customer) break;
            state.checkout.customerId = String(customer.id);
            state.checkout.customerName = customer.customer_name || '';
            state.checkout.customerPickerOpen = false;
            state.checkout.customerQuery = '';
            state.checkout.customerError = null;
            sheets.update(checkoutSheetHtml());
            break;
        }
        case 'line-inc':
        case 'line-dec': {
            if (!tab) break;
            const lineId = target.dataset.lineId;
            const items = [...(tab.items || [])];
            const idx = items.findIndex((i) => i.lineId === lineId);
            if (idx < 0) break;
            const item = { ...items[idx] };
            if (item.is_misc) break;
            const product = productById(item.product_id);
            const unitInfo = product ? pricing.resolveProductUnit(product, state.units, item.unit_id, item.unit_short_name) : { allow_decimal: false };
            const next = fmt.round3(Number(item.quantity || 0) + (action === 'line-inc' ? 1 : -1));
            if (next <= 0) {
                await removeLineWithUndo(tab.id, lineId);
                break;
            }
            if (!unitInfo.allow_decimal && Math.abs(next - Math.round(next)) > 0.0001) break;
            item.quantity = unitInfo.allow_decimal ? next : Math.round(next);
            items[idx] = item;
            await saveTabItems(tab.id, items);
            renderAll();
            if (action === 'line-inc') feedback('qty_incremented');
            break;
        }
        case 'line-delete': {
            if (!tab) break;
            await removeLineWithUndo(tab.id, target.dataset.lineId);
            break;
        }
        case 'undo-line-delete':
            await undoLineDelete();
            break;
        case 'park-cart':
            await parkActiveCart();
            break;
        case 'resume-held':
            await resumeLatestHeldCart();
            break;
        case 'misc-save':
            await saveMiscItemFromDraft();
            break;
        case 'clear-cart':
            await clearCart();
            break;
        case 'void-sale':
            await voidSale();
            break;
        case 'line-edit': {
            const lineId = target.dataset.lineId;
            const line = (tab?.items || []).find((i) => i.lineId === lineId);
            if (line?.is_misc) openMiscSheet({ lineId });
            else if (line) openItemSheet({ productId: line.product_id, lineId });
            break;
        }
        case 'sheet-close': {
            sheets.close();
            state.itemDraft = null;
            state.miscDraft = null;
            state.receipt = null;
            state.receiptVoidReason = '';
            state.receiptVoidError = null;
            state.importPreview = null;
            state.importError = null;
            renderAll();
            break;
        }
        case 'unit-select': {
            if (!state.itemDraft) break;
            const product = productById(state.itemDraft.productId);
            const unitId = target.dataset.unitId;
            const info = product ? pricing.resolveProductUnit(product, state.units, unitId, null) : null;
            state.itemDraft.unitId = unitId;
            if (info && !info.allow_decimal && state.itemDraft.quantityStr.includes('.')) {
                state.itemDraft.quantityStr = String(Math.max(1, Math.floor(parseFloat(state.itemDraft.quantityStr) || 1)));
            }
            state.itemDraft.error = null;
            sheets.update(itemSheetHtml());
            break;
        }
        case 'discount-type': {
            if (!state.itemDraft) break;
            state.itemDraft.discountType = target.dataset.type;
            sheets.update(itemSheetHtml());
            break;
        }
        case 'keypad': {
            handleKeypad(target.dataset.target, target.dataset.key);
            break;
        }
        case 'item-update':
            await updateItemFromDraft();
            break;
        case 'tax-pill': {
            if (currentDiscountTemplate()) break;
            state.checkout.taxPercentage = Number(target.dataset.value);
            state.checkout.reviewing = false;
            sheets.update(checkoutSheetHtml());
            break;
        }
        case 'discount-pill': {
            state.checkout.discountTemplate = null;
            state.checkout.beneficiaryError = null;
            state.checkout.discountPercentage = Number(target.dataset.value);
            state.checkout.reviewing = false;
            sheets.update(checkoutSheetHtml());
            break;
        }
        case 'discount-template': {
            const nextTemplate = target.dataset.template === 'pwd' ? 'pwd' : 'sc';
            if (state.checkout.discountTemplate === nextTemplate) {
                state.checkout.discountTemplate = null;
            } else {
                state.checkout.discountTemplate = nextTemplate;
                state.checkout.discountPercentage = 0;
            }
            state.checkout.beneficiaryError = null;
            state.checkout.reviewing = false;
            sheets.update(checkoutSheetHtml());
            if (state.checkout.discountTemplate) {
                document.querySelector('[data-testid="beneficiary-name"]')?.focus({ preventScroll: true });
            }
            break;
        }
        case 'quick-bill': {
            applyQuickBill(Number(target.dataset.value));
            state.checkout.reviewing = false;
            sheets.update(checkoutSheetHtml());
            break;
        }
        case 'toggle-split': {
            const lines = getLines(tab);
            const totals = checkoutTotals(lines);
            if (!state.checkout.splitMode) {
                state.checkout.splitMode = true;
                const currentPaid = Math.max(0, parseFloat(String(state.checkout.paidStr || '').replace(/,/g, '')) || 0);
                state.checkout.payments = [
                    { id: fmt.uuid(), method: 'Cash', amountStr: currentPaid > 0 ? fromCents(toCents(currentPaid)).toFixed(2) : '' },
                    { id: fmt.uuid(), method: 'GCash', amountStr: '' },
                ];
                state.checkout.activePaymentIndex = currentPaid > 0 && toCents(currentPaid) < toCents(totals.total) ? 1 : 0;
            } else {
                const current = checkoutPaymentState(totals);
                state.checkout.splitMode = false;
                state.checkout.payments = [];
                state.checkout.activePaymentIndex = 0;
                state.checkout.paidStr = current.paidCents > 0 ? fromCents(current.paidCents).toFixed(2) : '';
            }
            state.checkout.reviewing = false;
            sheets.update(checkoutSheetHtml());
            break;
        }
        case 'split-add-row': {
            ensureSplitRows();
            if (state.checkout.payments.length >= 5) break;
            const methods = configuredPaymentMethods();
            const used = new Set(state.checkout.payments.map((row) => row.method));
            const nextMethod = methods.find((method) => !used.has(method)) || methods[state.checkout.payments.length % methods.length] || 'Cash';
            state.checkout.payments.push({ id: fmt.uuid(), method: nextMethod, amountStr: '' });
            state.checkout.activePaymentIndex = state.checkout.payments.length - 1;
            state.checkout.reviewing = false;
            sheets.update(checkoutSheetHtml());
            break;
        }
        case 'split-remove-row': {
            if (!state.checkout.splitMode) break;
            ensureSplitRows();
            if (state.checkout.payments.length <= 1) break;
            const removeIndex = Number(target.dataset.index);
            if (!Number.isInteger(removeIndex) || removeIndex < 0 || removeIndex >= state.checkout.payments.length) break;
            state.checkout.payments.splice(removeIndex, 1);
            state.checkout.activePaymentIndex = Math.min(state.checkout.activePaymentIndex, state.checkout.payments.length - 1);
            state.checkout.reviewing = false;
            sheets.update(checkoutSheetHtml());
            break;
        }
        case 'review-back': {
            state.checkout.reviewing = false;
            sheets.update(checkoutSheetHtml());
            break;
        }
        case 'complete-sale': {
            if (preferences.submitSafety === 'review' && !state.checkout.reviewing) {
                const lines = getLines(tab);
                const totals = checkoutTotals(lines);
                const payment = checkoutPaymentState(totals);
                const issues = computeStockIssues(lines, state.products, state.tabs, state.activeTabId);
                const ready = lines.length > 0 && issues.length === 0 && payment.canCover;
                if (!ready) break;
                if (!validateStatutoryCheckout()) break;
                if (!validateCheckoutCustomer(payment)) break;
                state.checkout.reviewing = true;
                sheets.update(checkoutSheetHtml());
                break;
            }
            await completeSale();
            break;
        }
        case 'receipt-new-sale': {
            sheets.close();
            state.receipt = null;
            state.receiptVoidReason = '';
            state.receiptVoidExpanded = false;
            state.receiptVoidError = null;
            renderAll();
            break;
        }
        case 'receipt-void-open': {
            state.receiptVoidExpanded = true;
            if (sheets.getActiveName() === 'receipt' && state.receipt) {
                sheets.update(receiptSheetHtml(state.receipt));
            }
            break;
        }
        case 'receipt-void': {
            try {
                await voidReceiptSale();
            } catch (err) {
                state.receiptVoidError = err?.message || 'Could not void sale.';
                if (sheets.getActiveName() === 'receipt' && state.receipt) {
                    sheets.update(receiptSheetHtml(state.receipt));
                }
                showToast(state.receiptVoidError, 'error');
            }
            break;
        }
        case 'receipt-print-browser':
            fitReceiptPrintPage();
            window.print();
            break;
        case 'receipt-print':
            await printReceipt();
            break;
        case 'product-add': {
            const product = productById(target.dataset.productId);
            await addSearchProduct(product);
            break;
        }
        case 'backup-export':
            await exportBackup();
            break;
        case 'backup-import-trigger': {
            document.querySelector('[data-testid="backup-import-input"]')?.click();
            break;
        }
        case 'backup-merge':
            await applyImport('merge');
            break;
        case 'backup-replace':
            await applyImport('replace');
            break;
        case 'backup-cancel-import': {
            state.importPreview = null;
            state.importError = null;
            sheets.update(backupSheetHtml());
            break;
        }
        case 'sales-csv': {
            const csv = backup.salesCsv(state.sales);
            fmt.downloadBlob(`jade-pos-sales-${fmt.todayLocal()}.csv`, csv, 'text/csv');
            showToast("Today's sales CSV exported.");
            break;
        }
        case 'queue-sync-now': {
            await sync.runSync({ force: true });
            await reloadLocal();
            renderAll();
            if (sheets.getActiveName() === 'queue') sheets.update(queueSheetHtml());
            break;
        }
        case 'queue-retry':
            await retryQueueEntry(target.dataset.uuid);
            break;
        case 'queue-dismiss':
            await dismissQueueEntry(target.dataset.uuid);
            break;
        case 'queue-preview': {
            const sale = await db.sales.get(target.dataset.uuid);
            if (sale) openReceiptSheet(sale);
            break;
        }
        case 'queue-export-csv': {
            const salesByUuid = Object.fromEntries(state.sales.map((s) => [s.client_uuid, s]));
            fmt.downloadBlob('jade-pos-sync-queue.csv', backup.queueCsv(state.queue, salesByUuid), 'text/csv');
            showToast('Sync queue CSV exported.');
            break;
        }
        case 'sw-update': {
            const reg = window.__JADE_POS_SW_REG__;
            reg?.waiting?.postMessage({ type: 'SKIP_WAITING' });
            break;
        }
        default:
            break;
    }
}

function beginCartSwipe(event) {
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    if (event.isPrimary === false) return;
    const row = event.target.closest?.('.pos-cart-row');
    if (!row || !row.dataset.lineId) return;
    if (event.target.closest?.('input, textarea, select')) return;
    const tab = activeTab();
    if (!tab) return;
    cancelHold();
    cartSwipe = {
        row,
        lineId: row.dataset.lineId,
        tabId: tab.id,
        pointerId: event.pointerId,
        startX: event.clientX,
        startY: event.clientY,
        dx: 0,
        active: false,
    };
}

function moveCartSwipe(event) {
    if (!cartSwipe || event.pointerId !== cartSwipe.pointerId) return;
    const dx = event.clientX - cartSwipe.startX;
    const dy = event.clientY - cartSwipe.startY;
    if (!cartSwipe.active) {
        if (Math.hypot(dx, dy) < 10) return;
        if (Math.abs(dy) > Math.abs(dx) || dx > 0) {
            cartSwipe = null;
            return;
        }
        cartSwipe.active = true;
        cartSwipe.row.classList.add('is-swiping');
        try {
            cartSwipe.row.setPointerCapture?.(event.pointerId);
        } catch {
            // Pointer capture is optional.
        }
    }
    cartSwipe.dx = Math.max(-120, Math.min(0, dx));
    cartSwipe.row.style.transform = `translateX(${cartSwipe.dx}px)`;
}

function endCartSwipe(event) {
    if (!cartSwipe) return;
    if (event && event.pointerId !== undefined && event.pointerId !== cartSwipe.pointerId) return;
    const swipe = cartSwipe;
    cartSwipe = null;
    swipe.row.classList.remove('is-swiping');
    if (swipe.dx <= -64) {
        swipe.row.style.transform = '';
        suppressCartClickUntil = Date.now() + 400;
        removeLineWithUndo(swipe.tabId, swipe.lineId).catch((err) => {
            console.error(err);
            showToast(err?.message || 'Could not remove item.', 'error');
        });
    } else if (swipe.active) {
        suppressCartClickUntil = Date.now() + 120;
        swipe.row.style.transform = '';
    }
}

function bindEvents() {
    document.addEventListener('click', (event) => {
        if (event.target.closest?.('select[data-input="line-unit"]')) return;
        if (Date.now() < suppressCartClickUntil && event.target.closest?.('.pos-cart-row')) {
            event.preventDefault();
            event.stopPropagation();
            return;
        }
        const target = event.target.closest('[data-action]');
        if (!target) return;
        if (target.closest('[data-hold-confirm]')) return;
        const action = target.dataset.action;
        if (action === 'scanner-manual-form') return;
        event.preventDefault();
        handleAction(target).catch((err) => {
            console.error(err);
            showToast(err?.message || 'Something went wrong.', 'error');
        });
    });

    document.addEventListener('pointerdown', (event) => {
        const el = event.target.closest?.('[data-hold-confirm]');
        if (!el) return;
        if (event.pointerType === 'mouse' && event.button !== 0) return;
        if (event.isPrimary === false) return;
        startHold(el, event);
    });
    document.addEventListener('pointerup', () => cancelHold());
    document.addEventListener('pointercancel', () => cancelHold());
    document.addEventListener('pointermove', (event) => {
        if (!activeHold || activeHold.x === null) return;
        const dx = (event.clientX ?? activeHold.x) - activeHold.x;
        const dy = (event.clientY ?? activeHold.y) - activeHold.y;
        if (Math.hypot(dx, dy) > 16) cancelHold();
    });

    document.addEventListener('pointerdown', beginCartSwipe);
    document.addEventListener('pointermove', moveCartSwipe);
    document.addEventListener('pointerup', endCartSwipe);
    document.addEventListener('pointercancel', endCartSwipe);
    window.addEventListener('pointerup', endCartSwipe);
    document.addEventListener('focusin', (event) => {
        const input = event.target.closest?.('[data-input="split-amount"]');
        if (!input || !state.checkout.splitMode) return;
        const idx = Number(input.dataset.index);
        if (!Number.isFinite(idx)) return;
        state.checkout.activePaymentIndex = idx;
        document.querySelectorAll('[data-testid="split-row"]').forEach((row) => {
            row.classList.toggle('is-active', Number(row.dataset.index) === idx);
        });
        const bills = document.querySelector('[data-testid="quick-bills"]');
        if (bills) bills.innerHTML = quickBillsHtml(checkoutPaymentState(checkoutTotals(getLines(activeTab()))));
    });
    document.addEventListener('contextmenu', (event) => {
        if (event.target.closest?.('[data-hold-confirm]')) event.preventDefault();
    });
    document.addEventListener('keydown', (event) => {
        if (handleKeyboardWedge(event)) return;
        const lineEdit = event.target?.closest?.('[data-action="line-edit"][role="button"]');
        if (lineEdit && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            handleAction(lineEdit).catch((err) => {
                console.error(err);
                showToast(err?.message || 'Something went wrong.', 'error');
            });
            return;
        }
        if (event.key === 'Enter' && event.target?.dataset?.input === 'search') {
            event.preventDefault();
            const results = searchResultProducts();
            const q = state.searchQuery.trim().toLowerCase();
            const exact = results.find((p) => [p.code, p.barcode, p.name].some((value) => (value || '').toLowerCase() === q));
            addSearchProduct(exact || results[0]);
            return;
        }
        if (event.key === 'Enter' && event.target?.dataset?.input === 'misc-note') {
            event.preventDefault();
            saveMiscItemFromDraft().catch((err) => showToast(err?.message || 'Could not save item.', 'error'));
            return;
        }
        if (event.key !== ' ' && event.key !== 'Enter') return;
        const el = event.target.closest?.('[data-hold-confirm]');
        if (!el) return;
        event.preventDefault();
        if (event.repeat) return;
        if (activeHold?.el === el) return;
        startHold(el, event);
    });
    document.addEventListener('keyup', (event) => {
        if (event.key !== ' ' && event.key !== 'Enter') return;
        const el = event.target.closest?.('[data-hold-confirm]');
        if (!el) return;
        event.preventDefault();
        if (activeHold?.el === el) cancelHold();
    });
    window.addEventListener('blur', () => cancelHold());

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && state.wakeLock.preferred && !wakeLockSentinel) {
            requestWakeLock().catch(() => {});
        }
    });

    window.addEventListener('pagehide', () => {
        scanner.stop();
        if (state.scannerOpen) {
            state.scannerOpen = false;
            renderScanner();
        }
    });

    document.addEventListener('input', (event) => {
        const el = event.target;
        if (!el || !el.dataset) return;
        if (el.dataset.input === 'slide-complete') {
            handleSlideCommit(el);
            return;
        }
        if (el.dataset.input === 'split-amount') {
            if (!state.checkout.splitMode) return;
            const idx = Number(el.dataset.index);
            ensureSplitRows();
            if (!state.checkout.payments[idx]) return;
            state.checkout.payments[idx].amountStr = el.value;
            state.checkout.activePaymentIndex = idx;
            state.checkout.reviewing = false;
            document.querySelectorAll('[data-testid="split-row"]').forEach((row) => {
                row.classList.toggle('is-active', Number(row.dataset.index) === idx);
            });
            updateCheckoutLive();
            return;
        }
        if (el.dataset.input === 'shift-count' && state.shift) {
            state.shift.counts[el.dataset.denom] = el.value;
            state.shift.error = null;
            updateShiftLive();
            return;
        }
        if (el.dataset.input === 'shift-ewallet' && state.shift) {
            state.shift.ewalletStr = el.value;
            state.shift.error = null;
            updateShiftLive();
            return;
        }
        if (el.dataset.input === 'misc-amount' && state.miscDraft) {
            state.miscDraft.amountStr = el.value;
            state.miscDraft.error = null;
            const preview = Math.max(0, parseFloat(String(el.value || '').replace(/,/g, '')) || 0);
            let previewEl = document.querySelector('[data-testid="misc-amount-preview"]');
            if (preview > 0) {
                if (!previewEl) {
                    previewEl = document.createElement('div');
                    previewEl.className = 'mt-1 text-[11px] text-stone-500 tabular-nums';
                    previewEl.dataset.testid = 'misc-amount-preview';
                    el.insertAdjacentElement('afterend', previewEl);
                }
                previewEl.textContent = `Line total ${money(fmt.round2(preview))}`;
            } else if (previewEl) {
                previewEl.remove();
            }
            return;
        }
        if (el.dataset.input === 'misc-note' && state.miscDraft) {
            state.miscDraft.note = el.value;
            state.miscDraft.error = null;
            return;
        }
        if (el.dataset.input === 'receipt-void-reason') {
            state.receiptVoidReason = el.value;
            state.receiptVoidError = null;
            return;
        }
        if (el.dataset.input === 'checkout-customer-search') {
            state.checkout.customerQuery = el.value;
            state.checkout.customerError = null;
            const options = document.querySelector('[data-testid="checkout-customer-options"]');
            if (options) options.innerHTML = checkoutCustomerOptionsHtml();
            return;
        }
        if (el.dataset.input === 'beneficiary-name') {
            state.checkout.beneficiaryName = el.value;
            if (state.checkout.beneficiaryError) {
                state.checkout.beneficiaryError = null;
                document.querySelector('[data-testid="beneficiary-error"]')?.remove();
            }
            return;
        }
        if (el.dataset.input === 'beneficiary-id') {
            state.checkout.beneficiaryId = el.value;
            if (state.checkout.beneficiaryError) {
                state.checkout.beneficiaryError = null;
                document.querySelector('[data-testid="beneficiary-error"]')?.remove();
            }
            return;
        }
        if (el.dataset.input === 'item-discount' && state.itemDraft) {
            state.itemDraft.discountStr = el.value;
            updateItemLive();
        } else if (el.dataset.input === 'search') {
            state.searchQuery = el.value;
            renderSearchResults();
        }
    });

    document.addEventListener('change', (event) => {
        const el = event.target;
        if (el?.dataset?.input === 'line-unit') {
            changeLineUnit(el.dataset.lineId, el.value).catch((err) => {
                console.error(err);
                showToast(err?.message || 'Could not change unit.', 'error');
                renderAll();
            });
            return;
        }
        if (el?.dataset?.input === 'split-method') {
            if (!state.checkout.splitMode) return;
            const idx = Number(el.dataset.index);
            ensureSplitRows();
            if (state.checkout.payments[idx]) {
                state.checkout.payments[idx].method = el.value;
                state.checkout.activePaymentIndex = idx;
                state.checkout.reviewing = false;
                sheets.update(checkoutSheetHtml());
            }
            return;
        }
        if (el?.dataset?.input === 'slide-complete') {
            handleSlideCommit(el);
            return;
        }
        if (el?.dataset?.input === 'backup-file') {
            const file = el.files?.[0];
            handleBackupFile(file).catch((err) => {
                state.importError = err.message;
                if (sheets.getActiveName() === 'backup') sheets.update(backupSheetHtml());
            });
        }
    });

    window.addEventListener('beforeprint', () => {
        fitReceiptPrintPage();
        fitShiftReadingPrintPage();
    });

    document.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-action="scanner-manual-form"]');
        if (!form) return;
        event.preventDefault();
        const input = form.querySelector('[data-input="scanner-manual"]');
        const value = input?.value || '';
        if (input) input.value = '';
        handleScanCode(value);
    });
}

/* ------------------------------------------------------------------ */
/* Boot                                                                */
/* ------------------------------------------------------------------ */

async function boot() {
    applyPreferencesToRoot();
    mountShell();
    bindEvents();
    await db.open();
    if (config.canVoidSales === null || config.canVoidSales === undefined) {
        const storedCanVoid = await db.meta.get('can_void_sales');
        await setCanVoidSales(storedCanVoid?.value, false);
    } else {
        await setCanVoidSales(config.canVoidSales);
    }
    await ensureTabs();
    await ensureTabBuffer({ min: 2 });
    await reloadLocal();
    state.checkout.taxPercentage = defaultTaxRate();
    renderAll();

    // The precached shell is user-neutral. Load the current session's sync token at boot.
    if (navigator.onLine) {
        const session = await api.loadSession();
        if (session.unauthorized) {
            window.location.replace('/login');
            return;
        }
    }

    sync.start();
    registerServiceWorker();

    if (navigator.storage?.persist) {
        navigator.storage.persist().catch(() => {});
    }

    let resumedImport = null;
    if (navigator.onLine) {
        await sync.runSync();
        const sessionPayload = await fetchSessionPayload({ consume: true });
        if (sessionPayload) {
            await setCanVoidSales(sessionPayload.canVoidSales);
        }
        resumedImport = await importResumedSale(sessionPayload?.resumedSale || config.resumedSale || null);
        await reloadLocal();
        if (resumedImport?.tabId) state.activeTabId = resumedImport.tabId;
        renderAll();
        if (resumedImport) {
            if (resumedImport.repriceWarning) {
                showToast('Held sale resumed. Prices changed since hold; cart re-priced.', 'undo', { duration: 4200 });
            } else {
                showToast('Held sale resumed.');
            }
        }
    } else {
        await sync.refreshQueueCount();
        sync.emit();
    }

    if (state.wakeLock.preferred && state.wakeLock.supported) {
        requestWakeLock().catch(() => {});
    }

    root.dataset.ready = 'true';
    resolveReady();
}

window.__JADE_POS__ = {
    ready: readyPromise,
    db,
    config,
    pricing,
    state,
    sync: {
        runSync: (opts) => sync.runSync(opts),
        pushQueue: () => sync.pushQueue(),
        pullAll: () => sync.pullAll(),
        getState: () => sync.getState(),
        badgeText: () => sync.badgeText(),
        stop: () => sync.stop(),
    },
    backup: {
        buildBackup: () => backup.buildBackup(db),
        validateBackup: backup.validateBackup,
        importBackup: (data, mode) => backup.importBackup(db, data, mode),
    },
    getProducts: () => db.products.toArray(),
    getCustomers: () => db.customers.toArray(),
    getSales: () => db.sales.toArray(),
    getQueue: () => db.sync_queue.toArray(),
    getTabs: () => db.carts.toArray(),
    getPreferences: () => ({ ...preferences }),
    updatePreferences: (patch) => updatePreferences(patch),
    resetPreferences: () => updatePreferences({ ...DEFAULT_PREFERENCES }),
    preferences: {
        key: POS_PREFERENCES_KEY,
        get: () => ({ ...preferences }),
        set: (patch) => updatePreferences(patch),
        reset: () => updatePreferences({ ...DEFAULT_PREFERENCES }),
    },
    reloadLocal,
    renderAll,
    openItemSheet,
    openCheckoutSheet,
    openReceiptSheet,
    openSearchSheet,
    openMiscSheet,
    openBackupSheet,
    openQueueSheet,
    openPreferencesSheet,
    parkActiveCart,
    resumeLatestHeldCart,
    toggleWakeLock,
    getWakeLock: () => ({ ...state.wakeLock }),
    getCheckoutState: () => ({ ...state.checkout }),
    addProductToCart,
    handleScanCode,
    closeSheet: () => sheets.close(),
    getActiveSheet: () => sheets.getActiveName(),
};

boot().catch((err) => {
    console.error('Jade POS failed to start', err);
    root.innerHTML = `<div class="flex-1 flex items-center justify-center p-6 text-center text-sm text-red-600">Jade POS failed to start: ${fmt.escapeHtml(err?.message || err)}</div>`;
    root.dataset.ready = 'error';
    resolveReady();
});
