import { db } from './db.js';
import { parseEwalletText, recognizeReceipt } from '../inbox-ocr.js';

const DESTINATIONS = {
    expense: 'Expense',
    purchase: 'Purchase',
    utang_payment: 'Utang Payment',
    payment_proof: 'Payment Proof',
};

const ROUTE_DATASETS = {
    expense: 'inboxExpenseUrl',
    purchase: 'inboxPurchaseUrl',
    utang_payment: 'inboxUtangUrl',
};

const elements = {
    root: document.querySelector('[data-inbox-app]'),
    alert: document.querySelector('[data-inbox-alert]'),
    fileInput: document.querySelector('[data-inbox-file-input]'),
    list: document.querySelector('[data-inbox-list]'),
    empty: document.querySelector('[data-inbox-empty]'),
    emptyTitle: document.querySelector('[data-inbox-empty-title]'),
    emptyText: document.querySelector('[data-inbox-empty-text]'),
    tabs: Array.from(document.querySelectorAll('[data-inbox-filter]')),
    lightbox: document.querySelector('[data-inbox-lightbox]'),
    lightboxTitle: document.querySelector('[data-inbox-lightbox-title]'),
    lightboxBody: document.querySelector('[data-inbox-lightbox-body]'),
    lightboxClose: document.querySelector('[data-inbox-lightbox-close]'),
    toast: document.querySelector('[data-inbox-toast]'),
    toastText: document.querySelector('[data-inbox-toast-text]'),
    toastAction: document.querySelector('[data-inbox-toast-action]'),
};

const state = {
    items: [],
    filter: 'pending',
    objectUrls: new Map(),
    lightboxUrl: null,
    toastTimer: null,
    alertTimer: null,
    ocrJobs: new Map(),
};

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function makeUuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    const bytes = new Uint8Array(16);
    if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
        crypto.getRandomValues(bytes);
    } else {
        for (let i = 0; i < bytes.length; i += 1) bytes[i] = Math.floor(Math.random() * 256);
    }
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function inferMime(fileName) {
    const lower = String(fileName || '').toLowerCase();
    if (/\.pdf$/.test(lower)) return 'application/pdf';
    if (/\.jpe?g$/.test(lower)) return 'image/jpeg';
    if (/\.png$/.test(lower)) return 'image/png';
    if (/\.webp$/.test(lower)) return 'image/webp';
    return 'application/octet-stream';
}

function formatBytes(bytes) {
    const size = Number(bytes);
    if (!Number.isFinite(size) || size < 0) return 'Unknown size';
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(size < 10240 ? 1 : 0)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
}

function formatTimestamp(value) {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    try {
        return new Intl.DateTimeFormat(undefined, {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
        }).format(date);
    } catch {
        return date.toLocaleString();
    }
}

function hasBlob(item) {
    return Boolean(item && item.blob instanceof Blob && item.blob.size >= 0);
}

function isImage(item) {
    return String(item?.mime_type || '').toLowerCase().startsWith('image/');
}

function isPdf(item) {
    return String(item?.mime_type || '').toLowerCase().includes('pdf') || /\.pdf$/i.test(String(item?.file_name || ''));
}

function statusLabel(status) {
    if (status === 'reviewed') return 'Done';
    if (status === 'archived') return 'Archived';
    return 'Pending';
}

function dispatchChanged() {
    window.dispatchEvent(new CustomEvent('jade:inbox-changed'));
}

function revokeObjectUrls() {
    state.objectUrls.forEach((url) => {
        try {
            URL.revokeObjectURL(url);
        } catch {
            // Ignore already-revoked URLs.
        }
    });
    state.objectUrls.clear();
}

function showAlert(message, tone = 'success') {
    if (!elements.alert) return;
    window.clearTimeout(state.alertTimer);
    elements.alert.textContent = message;
    elements.alert.className = `inbox-alert${tone === 'error' ? ' inbox-alert-error' : ''}`;
    elements.alert.classList.remove('inbox-hidden');
    if (tone !== 'error') {
        state.alertTimer = window.setTimeout(() => {
            elements.alert?.classList.add('inbox-hidden');
        }, 6000);
    }
}

function hideToast() {
    window.clearTimeout(state.toastTimer);
    if (!elements.toast) return;
    elements.toast.classList.add('inbox-hidden');
    if (elements.toastAction) {
        elements.toastAction.classList.add('inbox-hidden');
        elements.toastAction.onclick = null;
    }
}

function showToast(message, { actionLabel = null, onAction = null, duration = 3600 } = {}) {
    if (!elements.toast || !elements.toastText) return;
    window.clearTimeout(state.toastTimer);
    elements.toastText.textContent = message;
    elements.toast.classList.remove('inbox-hidden');
    if (typesAreActionable(actionLabel, onAction)) {
        elements.toastAction.textContent = actionLabel;
        elements.toastAction.classList.remove('inbox-hidden');
        elements.toastAction.onclick = async () => {
            hideToast();
            await onAction();
        };
    } else {
        elements.toastAction.classList.add('inbox-hidden');
        elements.toastAction.onclick = null;
    }
    state.toastTimer = window.setTimeout(hideToast, duration);
}

function typesAreActionable(actionLabel, onAction) {
    return Boolean(actionLabel && typeof onAction === 'function');
}

function previewHtml(item) {
    if (hasBlob(item) && isImage(item)) {
        return `<img data-inbox-thumb="${escapeHtml(item.id)}" alt="" loading="lazy">`;
    }
    if (isPdf(item)) {
        return `
            <div class="inbox-file-icon" aria-label="PDF file">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
                <span>PDF</span>
            </div>`;
    }
    return `
        <div class="inbox-file-icon" aria-label="File">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5"/></svg>
            <span>File</span>
        </div>`;
}

function ocrHtml(item) {
    if (isPdf(item)) {
        return `
            <div class="inbox-ocr">
                <div class="inbox-ocr-note">PDF preview only — manual entry</div>
            </div>`;
    }
    if (!isImage(item)) return '';

    const key = String(item.id);
    const job = state.ocrJobs.get(key);
    const busy = Boolean(job?.busy);
    const label = item.ocr ? 'Read Text Again' : 'Read Text';
    const statusText = busy ? (job.status || 'Loading OCR engine…') : '';
    const errorHtml = job?.error
        ? `<div class="inbox-ocr-error" role="alert">${escapeHtml(job.error)}</div>`
        : '';

    let resultHtml = '';
    if (item.ocr) {
        const ocr = item.ocr;
        const confidence = ['high', 'medium', 'low'].includes(ocr.confidence) ? ocr.confidence : 'low';
        const rows = [
            ['Provider', ocr.provider || 'Unknown'],
            ['Amount', ocr.amount ? `₱${ocr.amount}` : 'Not found'],
            ['Reference No', ocr.reference_no || 'Not found'],
            ['Date', ocr.date || 'Not found'],
        ].map(([name, value]) => `
                <div class="inbox-ocr-row">
                    <dt>${escapeHtml(name)}</dt>
                    <dd>${escapeHtml(value)}</dd>
                </div>`).join('');
        resultHtml = `
            <div class="inbox-ocr-result">
                <div class="inbox-ocr-result-head">
                    <strong>Unverified draft suggestion</strong>
                    <span class="inbox-badge inbox-ocr-confidence inbox-ocr-confidence-${confidence}">${escapeHtml(confidence)} confidence</span>
                </div>
                <dl class="inbox-ocr-fields">${rows}</dl>
                <p class="inbox-ocr-hint">Check these values against the screenshot before use. Nothing is posted automatically.</p>
                ${ocr.raw_text ? `<details class="inbox-ocr-raw"><summary>Show raw text</summary><pre>${escapeHtml(ocr.raw_text)}</pre></details>` : ''}
            </div>`;
    }

    return `
        <div class="inbox-ocr" data-inbox-ocr-box="${escapeHtml(key)}">
            <button type="button" class="inbox-btn inbox-btn-secondary inbox-ocr-btn" data-inbox-action="ocr" data-inbox-id="${escapeHtml(key)}"${busy ? ' disabled aria-disabled="true"' : ''}>${busy ? 'Reading…' : escapeHtml(label)}</button>
            <div class="inbox-ocr-status" data-inbox-ocr-status="${escapeHtml(key)}" role="status" aria-live="polite">${escapeHtml(statusText)}</div>
            ${errorHtml}
            ${resultHtml}
        </div>`;
}

function cardHtml(item) {
    const status = item.status || 'pending';
    const sourceLabel = item.source === 'file_picker' ? 'Uploaded' : 'Shared';
    const fileName = item.file_name || 'Shared file';
    const meta = [formatBytes(item.size), formatTimestamp(item.created_at)].filter(Boolean).join(' · ');
    const captionParts = [];
    if (item.title && item.title !== fileName) captionParts.push(item.title);
    if (item.text) captionParts.push(item.text);
    if (item.url) captionParts.push(item.url);
    const caption = captionParts.join(' · ');
    const draftLabel = item.draft_destination ? DESTINATIONS[item.draft_destination] : null;
    const doneLabel = status === 'reviewed' ? 'Reopen' : 'Mark Done';
    const draftParts = Object.entries(ROUTE_DATASETS).map(([key, datasetKey]) => {
        const base = elements.root?.dataset?.[datasetKey] || '';
        if (!base) return '';
        const href = `${base}?inbox_id=${encodeURIComponent(item.id)}`;
        return `<a href="${escapeHtml(href)}" data-inbox-attach="${key}" data-inbox-id="${escapeHtml(item.id)}">${escapeHtml(DESTINATIONS[key])}</a>`;
    });
    draftParts.push(`<button type="button" data-inbox-draft="payment_proof" data-inbox-id="${escapeHtml(item.id)}">Payment Proof</button>`);
    const draftButtons = draftParts.join('');

    return `
        <article class="inbox-card" data-inbox-card="${escapeHtml(item.id)}">
            <div class="inbox-card-preview">${previewHtml(item)}</div>
            <div class="inbox-card-body">
                <div class="inbox-card-top">
                    <div class="inbox-card-title">${escapeHtml(fileName)}</div>
                </div>
                <div class="inbox-badges">
                    <span class="inbox-badge ${item.source === 'share_target' ? 'inbox-badge-shared' : ''}">${sourceLabel}</span>
                    <span class="inbox-badge inbox-badge-${status === 'pending' ? 'pending' : 'done'}">${statusLabel(status)}</span>
                    ${draftLabel ? `<span class="inbox-badge inbox-badge-draft">Draft: ${escapeHtml(draftLabel)}</span>` : ''}
                </div>
                <div class="inbox-card-meta">${escapeHtml(meta)}</div>
                ${caption ? `<div class="inbox-card-caption">${escapeHtml(caption)}</div>` : ''}
                ${ocrHtml(item)}
                <div class="inbox-actions">
                    <button type="button" class="inbox-btn inbox-btn-secondary" data-inbox-action="view" data-inbox-id="${escapeHtml(item.id)}">View Full</button>
                    <details class="inbox-draft">
                        <summary>Attach as Draft</summary>
                        <div class="inbox-draft-menu">${draftButtons}</div>
                    </details>
                    <button type="button" class="inbox-btn inbox-btn-secondary" data-inbox-action="done" data-inbox-id="${escapeHtml(item.id)}">${doneLabel}</button>
                    <button type="button" class="inbox-btn inbox-btn-danger" data-inbox-action="delete" data-inbox-id="${escapeHtml(item.id)}">Delete</button>
                </div>
            </div>
        </article>`;
}

function filteredItems() {
    if (state.filter === 'done') return state.items.filter((item) => (item.status || 'pending') !== 'pending');
    if (state.filter === 'all') return state.items;
    return state.items.filter((item) => (item.status || 'pending') === 'pending');
}

function updateTabs() {
    const counts = {
        pending: state.items.filter((item) => (item.status || 'pending') === 'pending').length,
        done: state.items.filter((item) => (item.status || 'pending') !== 'pending').length,
        all: state.items.length,
    };

    elements.tabs.forEach((tab) => {
        const filter = tab.dataset.inboxFilter || 'pending';
        const active = filter === state.filter;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', String(active));
        const countEl = tab.querySelector('[data-inbox-count]');
        if (countEl) countEl.textContent = String(counts[filter] ?? 0);
    });
}

function render() {
    if (!elements.list || !elements.empty) return;
    revokeObjectUrls();
    updateTabs();

    const visible = filteredItems();
    const isEmpty = visible.length === 0;
    elements.list.classList.toggle('inbox-hidden', isEmpty);
    elements.empty.classList.toggle('inbox-hidden', !isEmpty);

    if (isEmpty) {
        elements.list.innerHTML = '';
        if (state.items.length === 0) {
            elements.emptyTitle.textContent = 'Inbox is empty';
            elements.emptyText.textContent = 'Shared receipts and screenshots wait here until you review them. Nothing is posted automatically.';
        } else if (state.filter === 'pending') {
            elements.emptyTitle.textContent = 'No pending items';
            elements.emptyText.textContent = 'All caught up. Share a new receipt or upload a screenshot to add another draft.';
        } else if (state.filter === 'done') {
            elements.emptyTitle.textContent = 'No done items yet';
            elements.emptyText.textContent = 'Mark an item as done after you review it.';
        } else {
            elements.emptyTitle.textContent = 'Inbox is empty';
            elements.emptyText.textContent = 'Shared receipts and screenshots wait here until you review them. Nothing is posted automatically.';
        }
        return;
    }

    elements.list.innerHTML = visible.map(cardHtml).join('');

    visible.forEach((item) => {
        if (!hasBlob(item) || !isImage(item)) return;
        try {
            const url = URL.createObjectURL(item.blob);
            state.objectUrls.set(String(item.id), url);
            const img = elements.list.querySelector(`[data-inbox-thumb="${CSS.escape(String(item.id))}"]`);
            if (img) img.src = url;
        } catch (error) {
            console.warn('[inbox] Could not create image preview:', error);
        }
    });
}

async function loadItems() {
    try {
        state.items = await db.shared_inbox.orderBy('created_at').reverse().toArray();
    } catch (error) {
        console.error('[inbox] Could not load shared inbox:', error);
        state.items = [];
        showAlert('Could not open local Inbox storage. Reload the page or free some device storage.', 'error');
    }
    render();
}

async function addPickedFiles(files) {
    const list = Array.from(files || []);
    if (list.length === 0) return;

    const createdAt = new Date().toISOString();
    const records = list.map((file) => {
        const fileName = file.name || `upload-${Date.now()}`;
        return {
            client_uuid: makeUuid(),
            file_name: fileName,
            mime_type: file.type || inferMime(fileName),
            size: Number(file.size) || 0,
            source: 'file_picker',
            title: '',
            text: '',
            url: '',
            status: 'pending',
            created_at: createdAt,
            blob: file,
        };
    });

    try {
        await db.transaction('rw', db.shared_inbox, async () => {
            await db.shared_inbox.bulkAdd(records);
        });
        showAlert(`${records.length === 1 ? 'File' : `${records.length} files`} added to Inbox. Review before use.`, 'success');
        dispatchChanged();
        await loadItems();
    } catch (error) {
        console.error('[inbox] Upload failed:', error);
        showAlert('Could not save the file. Device storage may be full. Try a smaller file or free some storage.', 'error');
    }
}

async function markDraft(id, destination) {
    const key = Number(id);
    const item = await db.shared_inbox.get(key);
    if (!item) return;
    const label = DESTINATIONS[destination] || destination;
    try {
        await db.shared_inbox.put({
            ...item,
            draft_destination: destination,
            updated_at: new Date().toISOString(),
        });
        showAlert(`Saved as ${label} draft. Automatic posting is off.`, 'success');
        dispatchChanged();
        await loadItems();
    } catch (error) {
        console.error('[inbox] Could not save draft destination:', error);
        showAlert('Could not save the draft choice. Try again.', 'error');
    }
}

async function runOcr(id) {
    const key = String(id);
    if (state.ocrJobs.get(key)?.busy) return;

    const item = state.items.find((row) => String(row.id) === key) || await db.shared_inbox.get(Number(id));
    if (!item || !hasBlob(item) || !isImage(item) || isPdf(item)) return;

    state.ocrJobs.set(key, { busy: true, status: 'Loading OCR engine…', error: null });
    render();

    const setStatus = (text) => {
        const job = state.ocrJobs.get(key);
        if (job) job.status = text;
        const statusEl = elements.list?.querySelector(`[data-inbox-ocr-status="${CSS.escape(key)}"]`);
        if (statusEl) statusEl.textContent = text || '';
    };

    try {
        const rawText = await recognizeReceipt(item.blob, { onProgress: setStatus });
        const parsed = parseEwalletText(rawText);
        const ocr = { ...parsed, parsed_at: new Date().toISOString() };
        await db.shared_inbox.put({
            ...item,
            ocr,
            updated_at: new Date().toISOString(),
        });
        state.ocrJobs.delete(key);
        await loadItems();
    } catch (error) {
        console.error('[inbox] OCR failed:', error);
        const message = error?.code === 'OCR_OFFLINE_ASSET'
            ? error.message
            : 'Could not read text from this image. Check the screenshot or type the details manually.';
        state.ocrJobs.set(key, { busy: false, status: '', error: message });
        render();
    }
}

async function toggleDone(id) {
    const key = Number(id);
    const item = await db.shared_inbox.get(key);
    if (!item) return;
    const wasReviewed = item.status === 'reviewed';
    const previous = { status: item.status || 'pending', reviewed_at: item.reviewed_at || null };
    const updated = {
        ...item,
        status: wasReviewed ? 'pending' : 'reviewed',
        reviewed_at: wasReviewed ? null : new Date().toISOString(),
    };
    try {
        await db.shared_inbox.put(updated);
        dispatchChanged();
        await loadItems();
        showToast(wasReviewed ? 'Moved back to pending.' : 'Marked as done.', {
            actionLabel: 'Undo',
            duration: 7000,
            onAction: async () => {
                await db.shared_inbox.put({ ...item, ...previous });
                dispatchChanged();
                await loadItems();
            },
        });
    } catch (error) {
        console.error('[inbox] Could not update item status:', error);
        showAlert('Could not update this item. Try again.', 'error');
    }
}

async function deleteItem(id) {
    const key = Number(id);
    const record = await db.shared_inbox.get(key);
    if (!record) return;
    try {
        await db.shared_inbox.delete(key);
        dispatchChanged();
        await loadItems();
        showToast('Item deleted.', {
            actionLabel: 'Undo',
            duration: 8000,
            onAction: async () => {
                try {
                    await db.shared_inbox.put(record);
                    dispatchChanged();
                    await loadItems();
                    showAlert('Item restored to Inbox.', 'success');
                } catch (error) {
                    console.error('[inbox] Could not restore deleted item:', error);
                    showAlert('Could not restore the item. Device storage may be full.', 'error');
                }
            },
        });
    } catch (error) {
        console.error('[inbox] Could not delete item:', error);
        showAlert('Could not delete this item. Try again.', 'error');
    }
}

function closeLightbox() {
    if (!elements.lightbox) return;
    elements.lightbox.classList.add('inbox-hidden');
    elements.lightbox.setAttribute('aria-hidden', 'true');
    if (elements.lightboxBody) elements.lightboxBody.innerHTML = '';
    if (state.lightboxUrl) {
        try {
            URL.revokeObjectURL(state.lightboxUrl);
        } catch {
            // Ignore already-revoked URLs.
        }
        state.lightboxUrl = null;
    }
}

function openLightbox(item) {
    if (!elements.lightbox || !elements.lightboxBody) return;
    closeLightbox();

    const fileName = item.file_name || 'Shared file';
    const captionParts = [];
    if (item.title && item.title !== fileName) captionParts.push(item.title);
    if (item.text) captionParts.push(item.text);
    if (item.url) captionParts.push(item.url);
    const caption = captionParts.join(' · ');

    let mediaHtml = '';
    if (hasBlob(item)) {
        try {
            const url = URL.createObjectURL(item.blob);
            state.lightboxUrl = url;
            if (isImage(item)) {
                mediaHtml = `<img class="inbox-lightbox-media" src="${escapeHtml(url)}" alt="${escapeHtml(fileName)}">`;
            } else if (isPdf(item)) {
                mediaHtml = `<iframe class="inbox-lightbox-pdf" src="${escapeHtml(url)}" title="${escapeHtml(fileName)}"></iframe>`;
            } else {
                mediaHtml = `
                    <div class="inbox-lightbox-file">
                        <div class="inbox-card-preview" style="width:96px;height:96px;">${previewHtml(item)}</div>
                        <a class="inbox-btn inbox-btn-primary" href="${escapeHtml(url)}" download="${escapeHtml(fileName)}">Open / Download</a>
                    </div>`;
            }
        } catch (error) {
            console.warn('[inbox] Could not open file preview:', error);
        }
    }

    if (!mediaHtml) {
        mediaHtml = '<div class="inbox-lightbox-file"><p>No file preview is available for this item.</p></div>';
    }

    elements.lightboxTitle.textContent = fileName;
    elements.lightboxBody.innerHTML = `${mediaHtml}${caption ? `<div class="inbox-lightbox-caption">${escapeHtml(caption)}</div>` : ''}`;
    elements.lightbox.classList.remove('inbox-hidden');
    elements.lightbox.setAttribute('aria-hidden', 'false');
    elements.lightboxClose?.focus();
}

function closeOpenDraftMenus() {
    document.querySelectorAll('.inbox-draft[open]').forEach((details) => {
        details.open = false;
    });
}

function bindEvents() {
    elements.root.addEventListener('click', async (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) return;

        const filterButton = target.closest('[data-inbox-filter]');
        if (filterButton) {
            state.filter = filterButton.dataset.inboxFilter || 'pending';
            render();
            return;
        }

        if (target.closest('[data-inbox-upload]')) {
            elements.fileInput?.click();
            return;
        }

        const andDelete = target.closest('[data-inbox-action="delete"]');
        if (andDelete) {
            await deleteItem(andDelete.dataset.inboxId);
            return;
        }

        const action = target.closest('[data-inbox-action]');
        if (action) {
            const id = action.dataset.inboxId;
            if (action.dataset.inboxAction === 'view') {
                const item = state.items.find((row) => String(row.id) === String(id)) || await db.shared_inbox.get(Number(id));
                if (item) openLightbox(item);
            } else if (action.dataset.inboxAction === 'ocr') {
                await runOcr(id);
            } else if (action.dataset.inboxAction === 'done') {
                await toggleDone(id);
            }
            return;
        }

        const draftButton = target.closest('[data-inbox-draft]');
        if (draftButton) {
            const details = draftButton.closest('details');
            if (details) details.open = false;
            await markDraft(draftButton.dataset.inboxId, draftButton.dataset.inboxDraft);
        }
    });

    elements.fileInput?.addEventListener('change', async () => {
        const files = Array.from(elements.fileInput.files || []);
        elements.fileInput.value = '';
        await addPickedFiles(files);
    });

    elements.list?.addEventListener('click', (event) => {
        const draft = event.target instanceof Element ? event.target.closest('.inbox-draft') : null;
        if (!draft) return;
        document.querySelectorAll('.inbox-draft[open]').forEach((details) => {
            if (details !== draft) details.open = false;
        });
    });

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || !event.target.closest('.inbox-draft')) {
            closeOpenDraftMenus();
        }
    });

    elements.lightbox?.addEventListener('click', (event) => {
        if (event.target === elements.lightbox) closeLightbox();
    });
    elements.lightboxClose?.addEventListener('click', closeLightbox);

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        if (elements.lightbox && !elements.lightbox.classList.contains('inbox-hidden')) {
            closeLightbox();
        } else {
            closeOpenDraftMenus();
        }
    });

    window.addEventListener('pagehide', () => {
        revokeObjectUrls();
        closeLightbox();
    });
}

async function initInbox() {
    if (!elements.root || !elements.list || !elements.empty) return;

    bindEvents();

    const params = new URLSearchParams(window.location.search);
    if (params.get('shared') === '1') {
        showAlert('Shared item saved to Inbox. Review it before use.', 'success');
    } else if (params.get('error') === 'share_failed') {
        showAlert('Could not save the shared file. Device storage may be full. Try Upload Receipt / Screenshot instead.', 'error');
    }

    try {
        await db.open();
    } catch (error) {
        console.error('[inbox] Could not open database:', error);
    }

    await loadItems();
}

initInbox();
