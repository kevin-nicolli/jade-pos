const SHEET_LABELS = {
    item: 'Item quantity and unit',
    misc: 'Open price or misc item',
    checkout: 'Checkout and cash',
    receipt: 'Receipt',
    search: 'Search and keypad',
    backup: 'Backup and data',
    queue: 'Sync queue',
    preferences: 'POS preferences',
    shift: 'Shift close and cash count',
};

function getFocusable(panel) {
    const selector = 'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    return Array.from(panel.querySelectorAll(selector)).filter((el) => {
        if (el.closest('.hidden')) return false;
        return el.getClientRects().length > 0;
    });
}

function escapeSelector(value) {
    if (window.CSS?.escape) return window.CSS.escape(String(value));
    return String(value).replace(/["\\]/g, '\\$&');
}

export function createSheetManager() {
    let active = null;
    let lastFocus = null;
    let scope = {};

    function applyScope(el) {
        if (!el) return;
        Object.entries(scope).forEach(([key, value]) => {
            if (value !== undefined && value !== null) el.dataset[key] = String(value);
        });
    }

    function restoreFocus() {
        const target = lastFocus;
        lastFocus = null;
        if (!target || !target.isConnected) return;
        try {
            target.focus({ preventScroll: true });
        } catch {
            try { target.focus(); } catch { /* Focus restoration is best-effort. */ }
        }
    }

    function close() {
        if (!active) return;
        active.overlay.remove();
        active.panel.remove();
        active = null;
        restoreFocus();
    }

    function open({ name, html = '', dismissible = true }) {
        if (active) close();
        const opener = document.activeElement && document.activeElement !== document.body ? document.activeElement : null;
        lastFocus = opener && !opener.closest?.('.pos-sheet') ? opener : null;

        const overlay = document.createElement('div');
        overlay.className = 'pos-sheet-overlay fixed inset-0 z-40';
        overlay.dataset.testid = `sheet-overlay-${name}`;
        applyScope(overlay);

        const panel = document.createElement('div');
        panel.className = 'pos-sheet fixed inset-x-0 bottom-0 z-50 mx-auto max-w-lg rounded-t-2xl shadow-2xl flex flex-col max-h-[96dvh] outline-none';
        panel.dataset.testid = `sheet-${name}`;
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-modal', 'true');
        panel.setAttribute('aria-label', SHEET_LABELS[name] || String(name || 'Dialog').replace(/[-_]+/g, ' '));
        panel.tabIndex = -1;
        applyScope(panel);
        panel.innerHTML = `
            <div class="shrink-0 pt-2 pb-1 flex justify-center touch-none cursor-grab" data-sheet-handle>
                <div class="h-1.5 w-10 rounded-full pos-sheet-handle"></div>
            </div>
            <div class="flex-1 overflow-y-auto overscroll-contain px-4 pb-4" data-sheet-body></div>
        `;

        const body = panel.querySelector('[data-sheet-body]');
        body.innerHTML = html;

        const handle = panel.querySelector('[data-sheet-handle]');
        let startY = null;
        let deltaY = 0;

        handle.addEventListener('pointerdown', (event) => {
            if (!dismissible) return;
            startY = event.clientY;
            deltaY = 0;
            handle.setPointerCapture?.(event.pointerId);
        });
        handle.addEventListener('pointermove', (event) => {
            if (startY === null) return;
            deltaY = Math.max(0, event.clientY - startY);
            panel.style.transform = `translateY(${deltaY}px)`;
        });
        const endDrag = () => {
            if (startY === null) return;
            startY = null;
            panel.style.transform = '';
            if (deltaY > 80) close();
            deltaY = 0;
        };
        handle.addEventListener('pointerup', endDrag);
        handle.addEventListener('pointercancel', endDrag);

        if (dismissible) {
            overlay.addEventListener('click', () => close());
        }

        document.body.appendChild(overlay);
        document.body.appendChild(panel);

        active = { name, overlay, panel, body };
        try {
            panel.focus({ preventScroll: true });
        } catch {
            panel.focus();
        }
    }

    function update(html) {
        if (!active) return;
        const focus = document.activeElement && active.body.contains(document.activeElement) ? document.activeElement : null;
        const key = focus
            ? {
                testid: focus.dataset?.testid || '',
                id: focus.id || '',
                input: focus.dataset?.input || '',
                action: focus.dataset?.action || '',
                value: focus.dataset?.value || '',
                index: focus.dataset?.index || '',
            }
            : null;
        const selection = focus && typeof focus.selectionStart === 'number' && typeof focus.selectionEnd === 'number'
            ? { start: focus.selectionStart, end: focus.selectionEnd }
            : null;

        active.body.innerHTML = html;
        if (!key) return;

        let target = null;
        if (key.testid) target = active.body.querySelector(`[data-testid="${escapeSelector(key.testid)}"]`);
        if (!target && key.id) target = active.body.querySelector(`#${escapeSelector(key.id)}`);
        if (!target && key.input) target = active.body.querySelector(`[data-input="${escapeSelector(key.input)}"]`);
        if (!target && key.action) {
            let selector = `[data-action="${escapeSelector(key.action)}"]`;
            if (key.value !== '') selector += `[data-value="${escapeSelector(key.value)}"]`;
            if (key.index !== '') selector += `[data-index="${escapeSelector(key.index)}"]`;
            target = active.body.querySelector(selector);
        }
        if (!target || typeof target.focus !== 'function') return;

        try {
            target.focus({ preventScroll: true });
        } catch {
            target.focus();
        }
        if (selection && typeof target.setSelectionRange === 'function') {
            try {
                target.setSelectionRange(selection.start, selection.end);
            } catch {
                // Some input types do not support selection ranges.
            }
        }
    }

    function getActiveName() {
        return active ? active.name : null;
    }

    function setScope(next = {}) {
        scope = { ...scope, ...next };
        if (active) {
            applyScope(active.overlay);
            applyScope(active.panel);
        }
    }

    document.addEventListener('keydown', (event) => {
        if (!active) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }
        if (event.key !== 'Tab') return;

        const focusables = getFocusable(active.panel);
        if (focusables.length === 0) {
            event.preventDefault();
            active.panel.focus();
            return;
        }
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        const current = document.activeElement;

        if (event.shiftKey) {
            if (current === first || !active.panel.contains(current)) {
                event.preventDefault();
                last.focus();
            }
        } else if (current === last || !active.panel.contains(current)) {
            event.preventDefault();
            first.focus();
        }
    });

    return {
        open,
        close,
        update,
        getActiveName,
        setScope,
    };
}
