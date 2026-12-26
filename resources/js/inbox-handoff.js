/*
 * Shared Inbox draft handoff helper.
 * Reads OCR drafts from Dexie `shared_inbox` and pre-fills Expense, Purchase,
 * and Utang Payment forms. It never submits a form or posts any record.
 */

const DRAFT_PARAMS = ['inbox_id', 'inbox_client_uuid'];
let dbPromise = null;

function getDb() {
    if (!dbPromise) {
        dbPromise = import('./pos/db.js').then((module) => module.db);
    }
    return dbPromise;
}

export async function loadInboxDraft(idOrUuid) {
    const key = String(idOrUuid ?? '').trim();
    if (!key) return null;

    try {
        const db = await getDb();
        if (/^\d+$/.test(key)) {
            const item = await db.shared_inbox.get(Number(key));
            if (item) return item;
        }
        return (await db.shared_inbox.where('client_uuid').equals(key).first()) || null;
    } catch (error) {
        console.warn('[inbox-handoff] Could not read Inbox draft:', error);
        return null;
    }
}

export async function markInboxItemReviewed(idOrUuid, linkedType, linkedId = null) {
    const item = await loadInboxDraft(idOrUuid);
    if (!item) return false;

    const now = new Date().toISOString();
    try {
        const db = await getDb();
        await db.shared_inbox.put({
            ...item,
            status: 'reviewed',
            linked_type: linkedType || item.linked_type || null,
            linked_id: linkedId === null || linkedId === undefined
                ? (item.linked_id ?? null)
                : String(linkedId),
            reviewed_at: now,
            updated_at: now,
        });
        window.dispatchEvent(new CustomEvent('jade:inbox-changed'));
        return true;
    } catch (error) {
        console.warn('[inbox-handoff] Could not mark Inbox item as reviewed:', error);
        return false;
    }
}

export function clearDraftParam() {
    const url = new URL(window.location.href);
    DRAFT_PARAMS.forEach((name) => url.searchParams.delete(name));
    const search = url.searchParams.toString();
    window.history.replaceState(window.history.state, '', `${url.pathname}${search ? `?${search}` : ''}${url.hash}`);
}

function providerLabel(provider) {
    const raw = String(provider ?? '').trim();
    if (!raw || raw.toLowerCase() === 'unknown') return '';
    return raw;
}

export function paymentMethodForProvider(provider) {
    const label = providerLabel(provider).toLowerCase();
    if (label === 'gcash') return 'GCash';
    if (label === 'maya') return 'Maya';
    return null;
}

export function buildOcrNote(ocr) {
    if (!ocr) return '';
    const parts = [];
    const provider = providerLabel(ocr.provider);
    const reference = String(ocr.reference_no ?? '').trim();
    if (provider) parts.push(provider);
    if (reference) parts.push(`Ref ${reference}`);
    return parts.length ? `Inbox OCR: ${parts.join(' · ')}` : '';
}

export function todayInManila(now = new Date()) {
    try {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Manila',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).formatToParts(now);
        const get = (type) => parts.find((part) => part.type === type)?.value;
        const year = get('year');
        const month = get('month');
        const day = get('day');
        if (year && month && day) return `${year}-${month}-${day}`;
    } catch {
        // Fall through to the fixed UTC+8 offset.
    }
    return new Date(now.getTime() + 8 * 60 * 60 * 1000).toISOString().slice(0, 10);
}

export function normalizeOcrDate(value, now = new Date()) {
    const raw = String(value ?? '').trim();
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(raw);
    if (match) {
        const [year, month, day] = match.slice(1).map(Number);
        const check = new Date(Date.UTC(year, month - 1, day));
        if (
            check.getUTCFullYear() === year
            && check.getUTCMonth() === month - 1
            && check.getUTCDate() === day
        ) {
            return raw;
        }
    }
    return todayInManila(now);
}

function setSelectValue(select, value) {
    if (!select) return;
    const wanted = String(value).trim().toLowerCase();
    const option = Array.from(select.options).find(
        (item) => item.value && item.value.trim().toLowerCase() === wanted
    );
    if (!option) return;
    select.value = option.value;
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

function appendNote(field, line, ocr) {
    if (!field || !line) return;
    const existing = String(field.value || '').trim();
    const reference = String(ocr?.reference_no ?? '').trim();
    if (existing.includes(line)) return;
    if (reference && existing.includes(reference)) return;
    field.value = existing ? `${existing}\n${line}` : line;
    field.dispatchEvent(new Event('input', { bubbles: true }));
}

function applyDraftToForm(form, ocr) {
    if (ocr.amount) {
        const amountField = form.querySelector('[data-currency-input][name="paid_amount"]')
            || form.querySelector('[data-currency-input][name="amount"]');
        if (amountField) window.jadeSetCurrencyInput?.(amountField, ocr.amount);
    }

    const dateField = form.querySelector('input[name="date"]');
    if (dateField) {
        dateField.value = normalizeOcrDate(ocr.date);
        dateField.dispatchEvent(new Event('change', { bubbles: true }));
    }

    const method = paymentMethodForProvider(ocr.provider);
    if (method) setSelectValue(form.querySelector('select[name="payment_method"]'), method);

    // Only the sale payment form has a user-visible reference input.
    if (form.dataset.inboxForm === 'sale_payment' && ocr.reference_no) {
        const referenceField = form.querySelector('input[name="reference"]');
        if (referenceField && referenceField.type !== 'hidden') {
            referenceField.value = String(ocr.reference_no);
            referenceField.removeAttribute('readonly');
            referenceField.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    const noteField = form.querySelector('textarea[name="details"]')
        || form.querySelector('textarea[name="note"]');
    appendNote(noteField, buildOcrNote(ocr), ocr);
}

function removeDraftFromLinks() {
    document.querySelectorAll('a[href]').forEach((anchor) => {
        const url = new URL(anchor.href, window.location.href);
        if (!DRAFT_PARAMS.some((name) => url.searchParams.has(name))) return;
        DRAFT_PARAMS.forEach((name) => url.searchParams.delete(name));
        const search = url.searchParams.toString();
        anchor.href = `${url.pathname}${search ? `?${search}` : ''}${url.hash}`;
    });
}

export async function initInboxHandoff() {
    let thumbUrl = null;
    const revokeThumb = () => {
        if (!thumbUrl) return;
        URL.revokeObjectURL(thumbUrl);
        thumbUrl = null;
    };
    window.addEventListener('pagehide', revokeThumb);

    const reviewedEl = document.querySelector('[data-inbox-reviewed]');
    if (reviewedEl) {
        try {
            const data = JSON.parse(reviewedEl.dataset.inboxReviewed || '{}');
            if (data.inbox_id && data.linked_type) {
                await markInboxItemReviewed(data.inbox_id, data.linked_type, data.linked_id ?? null);
            }
        } catch (error) {
            console.warn('[inbox-handoff] Could not read reviewed marker:', error);
        }
        reviewedEl.remove();
    }

    const banner = document.querySelector('[data-inbox-draft-banner]');
    if (!banner) return;

    const form = document.querySelector('[data-inbox-form]');
    const statusEl = banner.querySelector('[data-inbox-draft-status]');
    const thumbImg = banner.querySelector('[data-inbox-draft-thumb]');
    const fallbackEl = banner.querySelector('[data-inbox-draft-thumb-fallback]');
    const setStatus = (text) => {
        if (statusEl) statusEl.textContent = text || '';
    };

    banner.querySelector('[data-inbox-draft-dismiss]')?.addEventListener('click', () => {
        document.querySelectorAll('form input[name="inbox_id"]').forEach((input) => input.remove());
        removeDraftFromLinks();
        clearDraftParam();
        revokeThumb();
        banner.remove();
    });

    setStatus('Loading Inbox draft…');
    const item = await loadInboxDraft(banner.dataset.inboxId || '');
    if (!item) {
        setStatus('Inbox draft not found on this device. Enter the values manually.');
        return;
    }

    const isImage = item.blob instanceof Blob
        && String(item.mime_type || '').toLowerCase().startsWith('image/');
    if (isImage && thumbImg) {
        try {
            thumbUrl = URL.createObjectURL(item.blob);
            thumbImg.src = thumbUrl;
            thumbImg.hidden = false;
            if (fallbackEl) fallbackEl.hidden = true;
        } catch (error) {
            console.warn('[inbox-handoff] Could not create draft preview:', error);
        }
    } else if (fallbackEl) {
        fallbackEl.hidden = false;
        fallbackEl.textContent = /pdf/i.test(String(item.mime_type || item.file_name || '')) ? 'PDF' : 'File';
    }

    if (!form) {
        setStatus('Draft attached. Continue to the next step.');
        return;
    }

    if (banner.dataset.inboxPrefill === '0') {
        setStatus('Your entered values were kept. Nothing is saved until you tap Save.');
        return;
    }

    const ocr = item.ocr || null;
    const hasOcr = Boolean(ocr)
        && Boolean(ocr.amount || ocr.reference_no || ocr.date || providerLabel(ocr.provider));
    if (!hasOcr) {
        setStatus('No OCR values found. Enter the values manually.');
        return;
    }

    applyDraftToForm(form, ocr);
    setStatus('Draft loaded. Check every field before you save. Nothing is posted automatically.');
}
