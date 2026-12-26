/* Backoffice UI behavior — vanilla JS, no CoreUI/Bootstrap runtime. */

const ready = (fn) => {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn, { once: true });
    } else {
        fn();
    }
};

function refreshPosServiceWorker() {
    if (!('serviceWorker' in navigator)) return;

    navigator.serviceWorker.getRegistrations()
        .then((registrations) => Promise.all(registrations.map(async (registration) => {
            try {
                await registration.update();
            } catch {
                // Ignore offline or server errors.
            }
            registration.waiting?.postMessage({ type: 'SKIP_WAITING' });
        })))
        .catch(() => {});
}

function initSidebar() {
    const body = document.body;
    const sidebar = document.querySelector('[data-admin-sidebar]');
    if (!sidebar) return;
    const overlay = document.querySelector('[data-admin-overlay]');
    const openBtn = document.querySelector('[data-admin-menu-open]');
    const closeEls = document.querySelectorAll('[data-admin-menu-open], [data-admin-menu-close]');
    const toggleBtn = document.querySelector('[data-admin-sidebar-toggle]');
    let lastFocus = null;

    const openDrawer = () => {
        lastFocus = document.activeElement;
        sidebar.classList.remove('-translate-x-full');
        overlay?.classList.remove('hidden');
        openBtn?.setAttribute('aria-expanded', 'true');
        document.body.classList.add('overflow-hidden', 'lg:overflow-auto');
        sidebar.querySelector('a, button')?.focus();
    };
    const closeDrawer = () => {
        sidebar.classList.add('-translate-x-full');
        overlay?.classList.add('hidden');
        openBtn?.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('overflow-hidden', 'lg:overflow-auto');
        lastFocus?.focus?.();
    };

    document.querySelectorAll('[data-admin-menu-open]').forEach((el) => el.addEventListener('click', openDrawer));
    document.querySelectorAll('[data-admin-menu-close]').forEach((el) => el.addEventListener('click', closeDrawer));
    overlay?.addEventListener('click', closeDrawer);

    const collapsed = localStorage.getItem('jade-admin-sidebar-collapsed') === '1';
    if (collapsed) body.classList.add('admin-sidebar-collapsed');
    const syncToggle = () => {
        const isCollapsed = body.classList.contains('admin-sidebar-collapsed');
        toggleBtn?.setAttribute('aria-expanded', String(!isCollapsed));
        toggleBtn?.setAttribute('title', isCollapsed ? 'Expand sidebar' : 'Collapse sidebar');
        toggleBtn?.setAttribute('aria-label', isCollapsed ? 'Expand sidebar' : 'Collapse sidebar');
    };
    syncToggle();
    toggleBtn?.addEventListener('click', () => {
        body.classList.toggle('admin-sidebar-collapsed');
        localStorage.setItem('jade-admin-sidebar-collapsed', body.classList.contains('admin-sidebar-collapsed') ? '1' : '0');
        syncToggle();
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (!overlay?.classList.contains('hidden')) closeDrawer();
        closeConfirmModal();
        document.querySelectorAll('[data-modal]:not(.hidden)').forEach((modal) => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            modal.setAttribute('aria-hidden', 'true');
        });
    });
}

function initToasts() {
    document.querySelectorAll('[data-toast]').forEach((toast) => {
        const dismiss = () => {
            toast.classList.add('opacity-0', 'translate-y-1', 'transition', 'duration-200');
            setTimeout(() => toast.remove(), 220);
        };
        toast.querySelector('[data-toast-close]')?.addEventListener('click', dismiss);
        setTimeout(dismiss, 5200);
    });
}

let pendingConfirmForm = null;
let pendingConfirmNeedsReason = false;
function closeConfirmModal() {
    const modal = document.querySelector('[data-confirm-modal]');
    if (!modal || modal.classList.contains('hidden')) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    pendingConfirmForm = null;
    pendingConfirmNeedsReason = false;
    const reasonWrap = modal.querySelector('[data-confirm-reason-wrap]');
    const reasonError = modal.querySelector('[data-confirm-reason-error]');
    reasonWrap?.classList.add('hidden');
    reasonError?.classList.add('hidden');
}
function initConfirmModal() {
    const modal = document.querySelector('[data-confirm-modal]');
    if (!modal) return;
    const messageEl = modal.querySelector('[data-confirm-message]');
    const titleEl = modal.querySelector('[data-confirm-title]');
    const acceptEl = modal.querySelector('[data-confirm-accept]');
    const cancelEl = modal.querySelector('[data-confirm-cancel]');
    const reasonWrap = modal.querySelector('[data-confirm-reason-wrap]');
    const reasonInput = modal.querySelector('[data-confirm-reason-input]');
    const reasonError = modal.querySelector('[data-confirm-reason-error]');

    const open = (form, trigger) => {
        pendingConfirmForm = form;
        titleEl.textContent = trigger?.dataset.confirmTitle || form.dataset.confirmTitle || 'Are you sure?';
        messageEl.textContent = trigger?.dataset.confirm || form.dataset.confirm || 'This action cannot be undone.';
        acceptEl.textContent = trigger?.dataset.confirmLabel || form.dataset.confirmLabel || 'Confirm';
        const hasTriggerReason = trigger?.hasAttribute('data-confirm-reason');
        const hasFormReason = form.hasAttribute('data-confirm-reason');
        const reasonConfig = hasTriggerReason ? trigger.getAttribute('data-confirm-reason') : (hasFormReason ? form.getAttribute('data-confirm-reason') : '');
        pendingConfirmNeedsReason = hasTriggerReason || hasFormReason;
        if (reasonWrap && reasonInput) {
            reasonWrap.classList.toggle('hidden', !pendingConfirmNeedsReason);
            reasonInput.value = '';
            reasonInput.setAttribute('aria-required', pendingConfirmNeedsReason ? 'true' : 'false');
            const placeholder = reasonConfig && !['1', 'true'].includes(reasonConfig.trim().toLowerCase())
                ? reasonConfig
                : 'Explain why this record is changing';
            reasonInput.placeholder = placeholder;
        }
        reasonError?.classList.add('hidden');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        (pendingConfirmNeedsReason && reasonInput ? reasonInput : cancelEl).focus();
    };

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        const message = form.dataset.confirm || e.submitter?.dataset.confirm;
        if (!message) return;
        e.preventDefault();
        open(form, e.submitter);
    }, true);

    reasonInput?.addEventListener('input', () => reasonError?.classList.add('hidden'));

    acceptEl?.addEventListener('click', () => {
        const form = pendingConfirmForm;
        if (!form) return closeConfirmModal();
        if (pendingConfirmNeedsReason && reasonInput) {
            const reason = reasonInput.value.trim();
            if (!reason) {
                reasonError?.classList.remove('hidden');
                reasonInput.focus();
                return;
            }
            let hidden = form.querySelector('input[type="hidden"][name="reason"]');
            if (!hidden) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'reason';
                form.appendChild(hidden);
            }
            hidden.value = reason;
        }
        closeConfirmModal();
        form.dataset.submitting = '1';
        setButtonLoading(form.querySelector('button[type="submit"]'), true);
        form.submit();
    });
    cancelEl?.addEventListener('click', closeConfirmModal);
    modal.addEventListener('click', (e) => { if (e.target === modal) closeConfirmModal(); });
}

function setButtonLoading(button, loading) {
    if (!button) return;
    if (loading) {
        if (button.dataset.originalHtml === undefined) button.dataset.originalHtml = button.innerHTML;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.innerHTML = '<span class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true"></span><span>Saving…</span>';
    } else {
        button.disabled = false;
        button.removeAttribute('aria-busy');
        if (button.dataset.originalHtml !== undefined) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
    }
}

function initForms() {
    const forms = document.querySelectorAll('main form, form[data-admin-form]');
    forms.forEach((form) => {
        if (form.dataset.adminBound === '1') return;
        form.dataset.adminBound = '1';
        form.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            if (!form.checkValidity()) return;
            const submitter = e.submitter || form.querySelector('button[type="submit"], button:not([type])');
            if (submitter && !form.dataset.confirm) {
                // Let the browser paint the loading state before navigating.
                setButtonLoading(submitter, true);
                setTimeout(() => {
                    // Restore if the browser blocks navigation (HTML validation edge cases).
                    if (document.visibilityState === 'visible' && submitter.dataset.originalHtml !== undefined) {
                        setButtonLoading(submitter, false);
                    }
                }, 6000);
            }
        });
    });

    const firstInvalid = document.querySelector('[aria-invalid="true"], .is-invalid');
    if (firstInvalid && !firstInvalid.closest('[data-confirm-modal]')) {
        firstInvalid.focus({ preventScroll: false });
    }
}

function initUnsavedGuard() {
    const snapshot = (form) => JSON.stringify([...new FormData(form).entries()].filter(([key]) => !key.startsWith('_token')));
    const baselines = new WeakMap();
    document.querySelectorAll('form[data-guard-unsaved]').forEach((form) => {
        baselines.set(form, snapshot(form));
        form.addEventListener('submit', () => {
            form.dataset.submitting = '1';
        });
    });
    window.addEventListener('beforeunload', (e) => {
        let dirty = false;
        document.querySelectorAll('form[data-guard-unsaved]').forEach((form) => {
            if (form.dataset.submitting === '1') return;
            if (baselines.get(form) !== snapshot(form)) dirty = true;
        });
        if (dirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
}

function initModals() {
    const closeModal = (modal) => {
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        modal.setAttribute('aria-hidden', 'true');
    };
    document.addEventListener('click', (e) => {
        const open = e.target.closest('[data-toggle="modal"][data-target]');
        if (open) {
            const target = document.querySelector(open.dataset.target);
            if (target) {
                target.classList.remove('hidden');
                target.classList.add('flex');
                target.setAttribute('aria-hidden', 'false');
                target.querySelector('input:not([type="hidden"]), select, textarea, button')?.focus();
            }
        }
        const close = e.target.closest('[data-dismiss="modal"]');
        if (close) closeModal(close.closest('[data-modal]'));
        const alertClose = e.target.closest('[data-dismiss="alert"]');
        if (alertClose) alertClose.closest('[data-alert], .alert')?.remove();
        if (e.target.matches?.('[data-modal]')) closeModal(e.target);
    });
}

const debounce = (fn, ms = 220) => {
    let timer = null;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), ms);
    };
};

function makeEmptyState(title, description, onReset) {
    const wrap = document.createElement('div');
    wrap.className = 'flex flex-col items-center justify-center gap-2 px-4 py-9 text-center';
    const icon = document.createElement('div');
    icon.className = 'grid h-11 w-11 place-items-center rounded-2xl border border-stone-200 bg-stone-50 text-xs font-bold text-stone-400';
    icon.textContent = '0';
    const heading = document.createElement('p');
    heading.className = 'text-sm font-semibold text-stone-800';
    heading.textContent = title;
    const text = document.createElement('p');
    text.className = 'max-w-xs text-xs text-stone-500';
    text.textContent = description;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'mt-1 inline-flex min-h-[48px] items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-xs font-semibold text-stone-700 hover:bg-stone-50';
    button.textContent = 'Reset filters';
    button.addEventListener('click', onReset);
    wrap.append(icon, heading, text, button);
    return wrap;
}

function rowToCard(tr, headers, actionIndex) {
    const cells = Array.from(tr.children).filter((td) => td.tagName === 'TD');
    if (!cells.length || cells.length === 1) return null;
    const titleNames = /^(name|product|customer|supplier|reference|title|role|category|code)$/i;
    let titleIdx = cells.findIndex((td, idx) => {
        if (idx === actionIndex) return false;
        const label = (headers[idx] || '').trim();
        if (!titleNames.test(label)) return false;
        return (td.textContent || '').trim().length > 0;
    });
    if (titleIdx === -1) {
        let bestScore = -1;
        cells.forEach((td, idx) => {
            if (idx === actionIndex) return;
            const label = (headers[idx] || '').trim();
            if (/created|image|action/i.test(label)) return;
            const text = (td.textContent || '').trim();
            if (!text) return;
            const score = text.length;
            if (score > bestScore) { bestScore = score; titleIdx = idx; }
        });
    }
    if (titleIdx === -1) titleIdx = actionIndex === 0 ? 1 : 0;

    const card = document.createElement('article');
    card.className = 'admin-mobile-card';
    const head = document.createElement('div');
    head.className = 'flex items-start justify-between gap-2';
    const title = document.createElement('div');
    title.className = 'min-w-0 break-words text-sm font-bold text-stone-900';
    title.innerHTML = cells[titleIdx].innerHTML;
    head.append(title);

    const meta = document.createElement('dl');
    meta.className = 'admin-mobile-meta';
    cells.forEach((td, idx) => {
        if (idx === titleIdx) return;
        if (idx === actionIndex) return;
        const label = (headers[idx] || '').trim();
        const value = (td.textContent || '').trim();
        const hasMedia = td.querySelector('img');
        if (!label || (!value && !hasMedia)) return;
        const group = document.createElement('div');
        if (/permissions/i.test(label) || td.querySelector('details')) {
            group.className = 'col-span-2';
        }
        const dt = document.createElement('dt');
        dt.textContent = label;
        const dd = document.createElement('dd');
        if (hasMedia) dd.append(td.querySelector('img').cloneNode(true));
        if (value) {
            const span = document.createElement('span');
            span.innerHTML = td.innerHTML;
            dd.append(span);
        }
        group.append(dt, dd);
        meta.append(group);
    });
    if (meta.children.length) card.append(head, meta); else card.append(head);

    if (actionIndex >= 0 && cells[actionIndex]) {
        const actions = document.createElement('div');
        actions.className = 'admin-mobile-actions';
        Array.from(cells[actionIndex].childNodes).forEach((node) => actions.appendChild(node.cloneNode(true)));
        if (actions.children.length) card.append(actions);
    }
    return card;
}

function buildPager(container, info, onPage) {
    container.innerHTML = '';
    const pages = info.pages || 0;
    const current = info.page || 0;
    if (pages <= 1) return;
    const add = (label, page, opts = {}) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = label;
        if (opts.current) btn.classList.add('is-current');
        if (opts.disabled) btn.disabled = true;
        if (opts.aria) btn.setAttribute('aria-label', opts.aria);
        btn.addEventListener('click', () => onPage(page));
        container.appendChild(btn);
    };
    add('‹', current - 1, { disabled: current === 0, aria: 'Previous page' });
    const windowStart = Math.max(0, Math.min(current - 2, pages - 5));
    const windowEnd = Math.min(pages - 1, windowStart + 4);
    for (let i = windowStart; i <= windowEnd; i++) add(String(i + 1), i, { current: i === current });
    add('›', current + 1, { disabled: current >= pages - 1, aria: 'Next page' });
}

function initDataTableShell(shell) {
    const $ = window.jQuery;
    if (!shell || shell.dataset.enhanced === '1' || !$ || !$.fn || !$.fn.DataTable) return false;
    const table = shell.querySelector('table.admin-datatable');
    if (!table) return false;
    if (!$(table).hasClass('dataTable')) return false;

    const dt = $(table).DataTable();
    shell.dataset.enhanced = '1';
    shell.classList.add('admin-enhanced');

    const searchInput = shell.querySelector('[data-table-search]');
    const filterOpen = shell.querySelector('[data-table-filter-open]');
    const filterBackdrop = shell.querySelector('[data-filter-backdrop]');
    const filterCol = shell.querySelector('[data-filter-column]');
    const filterValue = shell.querySelector('[data-filter-value]');
    const filterApply = shell.querySelector('[data-filter-apply]');
    const filterClear = shell.querySelector('[data-filter-clear]');
    const filterClose = shell.querySelector('[data-filter-close]');
    const sortSelect = shell.querySelector('[data-table-sort-col]');
    const sortDirBtn = shell.querySelector('[data-table-sort-dir]');
    const lengthSelect = shell.querySelector('[data-table-length]');
    const chipsEl = shell.querySelector('[data-active-filters]');
    const infoEl = shell.querySelector('[data-table-info]');
    const pagerEl = shell.querySelector('[data-table-pager]');
    const mobileList = shell.querySelector('[data-mobile-list]');
    const filterCount = shell.querySelector('[data-filter-count]');
    const initialOrder = dt.order();
    const headers = Array.from(table.querySelectorAll('thead th')).map((th) => (th.textContent || '').trim());
    const columnFilters = new Map();
    let sortDir = 'asc';

    const searchableColumns = headers.map((label, index) => ({ label, index })).filter((c) => c.label && c.label.toLowerCase() !== 'action');
    searchableColumns.forEach((col) => {
        if (sortSelect) {
            const opt = document.createElement('option');
            opt.value = String(col.index);
            opt.textContent = col.label;
            sortSelect.appendChild(opt);
        }
        if (filterCol) {
            const opt = document.createElement('option');
            opt.value = String(col.index);
            opt.textContent = col.label;
            filterCol.appendChild(opt);
        }
    });
    if (lengthSelect) lengthSelect.value = String(dt.page.len() || 10);

    const actionIndex = headers.findIndex((h) => h.toLowerCase() === 'action');
    const resolvedActionIndex = actionIndex >= 0 ? actionIndex : headers.length - 1;

    const resetFilters = () => {
        columnFilters.clear();
        dt.search('');
        dt.columns().search('');
        if (searchInput) searchInput.value = '';
        dt.draw();
    };

    const renderChips = () => {
        if (!chipsEl) return;
        chipsEl.innerHTML = '';
        const items = [];
        if (searchInput?.value.trim()) items.push({ label: `Search: ${searchInput.value.trim()}`, type: 'search' });
        columnFilters.forEach((value, index) => items.push({ label: `${headers[index]}: ${value}`, type: 'column', index }));
        if (filterCount) {
            const count = items.length;
            filterCount.textContent = String(count);
            filterCount.classList.toggle('hidden', count === 0);
        }
        if (!items.length) return;
        items.forEach((item) => {
            const chip = document.createElement('span');
            chip.className = 'admin-chip';
            const text = document.createElement('span');
            text.textContent = item.label;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.setAttribute('aria-label', `Remove ${item.label}`);
            remove.innerHTML = '&times;';
            remove.addEventListener('click', () => {
                if (item.type === 'search') {
                    if (searchInput) searchInput.value = '';
                    dt.search('').draw();
                } else {
                    columnFilters.delete(item.index);
                    dt.column(item.index).search('').draw();
                }
            });
            chip.append(text, remove);
            chipsEl.appendChild(chip);
        });
        const clearAll = document.createElement('button');
        clearAll.type = 'button';
        clearAll.className = 'inline-flex min-h-[36px] items-center rounded-lg px-2 text-xs font-semibold text-stone-500 underline-offset-2 hover:text-stone-800 hover:underline';
        clearAll.textContent = 'Clear all';
        clearAll.addEventListener('click', resetFilters);
        chipsEl.appendChild(clearAll);
    };

    const renderMobile = () => {
        if (!mobileList) return;
        mobileList.innerHTML = '';
        const nodes = dt.rows({ page: 'current' }).nodes().toArray();
        const visible = nodes.filter((tr) => !tr.querySelector('td.dataTables_empty'));
        if (!visible.length) {
            mobileList.appendChild(makeEmptyState('No matching records', 'Try changing your search or clearing the filters.', resetFilters));
            return;
        }
        visible.forEach((tr) => {
            const card = rowToCard(tr, headers, resolvedActionIndex);
            if (card) mobileList.appendChild(card);
        });
    };

    const renderEmptyDesktop = () => {
        const emptyCell = table.querySelector('tbody td.dataTables_empty');
        if (!emptyCell) return;
        emptyCell.innerHTML = '';
        emptyCell.appendChild(makeEmptyState('No matching records', 'Try changing your search or clearing the filters.', resetFilters));
    };

    const renderFooter = () => {
        const info = dt.page.info();
        if (infoEl) {
            infoEl.textContent = info.recordsDisplay === 0
                ? 'No records to show'
                : `Showing ${info.start + 1}–${info.end} of ${info.recordsDisplay.toLocaleString()} records`;
        }
        if (pagerEl) buildPager(pagerEl, info, (page) => dt.page(page).draw('page'));
    };

    const sync = () => {
        renderEmptyDesktop();
        renderMobile();
        renderFooter();
        renderChips();
        shell.classList.remove('is-loading');
    };

    dt.on('preDraw', () => shell.classList.add('is-loading'));
    dt.on('draw', sync);

    searchInput?.addEventListener('input', debounce(() => {
        dt.search(searchInput.value.trim()).draw();
    }));

    lengthSelect?.addEventListener('change', () => dt.page.len(Number(lengthSelect.value) || 10).draw());

    sortSelect?.addEventListener('change', () => {
        if (!sortSelect.value) dt.order(initialOrder).draw();
        else dt.order([[Number(sortSelect.value), sortDir]]).draw();
    });
    sortDirBtn?.addEventListener('click', () => {
        sortDir = sortDir === 'asc' ? 'desc' : 'asc';
        sortDirBtn.textContent = sortDir === 'asc' ? '↑' : '↓';
        sortDirBtn.setAttribute('aria-label', sortDir === 'asc' ? 'Sort ascending' : 'Sort descending');
        if (sortSelect?.value) dt.order([[Number(sortSelect.value), sortDir]]).draw();
    });

    const closeFilter = () => filterBackdrop?.classList.remove('is-open');
    filterOpen?.addEventListener('click', () => {
        const first = filterCol?.options[0]?.value;
        if (filterCol && first && !filterCol.value) filterCol.value = first;
        if (filterCol && filterValue && filterCol.value) filterValue.value = columnFilters.get(Number(filterCol.value)) || '';
        filterBackdrop?.classList.add('is-open');
        setTimeout(() => filterValue?.focus(), 40);
    });
    filterClose?.addEventListener('click', closeFilter);
    filterBackdrop?.addEventListener('click', (e) => { if (e.target === filterBackdrop) closeFilter(); });
    filterCol?.addEventListener('change', () => {
        if (filterValue) filterValue.value = columnFilters.get(Number(filterCol.value)) || '';
    });
    const applyFilter = () => {
        if (!filterCol || !filterValue) return;
        const index = Number(filterCol.value);
        const value = filterValue.value.trim();
        if (value) {
            columnFilters.set(index, value);
            dt.column(index).search(value).draw();
        } else {
            columnFilters.delete(index);
            dt.column(index).search('').draw();
        }
        closeFilter();
    };
    filterApply?.addEventListener('click', applyFilter);
    filterValue?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); applyFilter(); } });
    filterClear?.addEventListener('click', () => { resetFilters(); closeFilter(); });

    sync();
    return true;
}

function initStaticTableShell(shell) {
    if (!shell || shell.dataset.enhanced === '1') return true;
    const table = shell.querySelector('[data-static-table]');
    if (!table) return false;
    shell.dataset.enhanced = '1';
    shell.classList.add('admin-enhanced');

    const headers = Array.from(table.querySelectorAll('thead th')).map((th) => (th.textContent || '').trim());
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    const searchInput = shell.querySelector('[data-table-search]');
    const filterOpen = shell.querySelector('[data-table-filter-open]');
    const filterBackdrop = shell.querySelector('[data-filter-backdrop]');
    const filterCol = shell.querySelector('[data-filter-column]');
    const filterValue = shell.querySelector('[data-filter-value]');
    const filterApply = shell.querySelector('[data-filter-apply]');
    const filterClear = shell.querySelector('[data-filter-clear]');
    const filterClose = shell.querySelector('[data-filter-close]');
    const sortSelect = shell.querySelector('[data-table-sort-col]');
    const sortDirBtn = shell.querySelector('[data-table-sort-dir]');
    const lengthSelect = shell.querySelector('[data-table-length]');
    const chipsEl = shell.querySelector('[data-active-filters]');
    const infoEl = shell.querySelector('[data-table-info]');
    const pagerEl = shell.querySelector('[data-table-pager]');
    const mobileList = shell.querySelector('[data-mobile-list]');
    const filterCount = shell.querySelector('[data-filter-count]');
    const originalOrder = [...rows];
    const columnFilters = new Map();
    let page = 0;
    let length = 10;
    let sortIndex = null;
    let sortDir = 'asc';
    let emptyRow = null;
    const actionIndex = headers.findIndex((h) => h.toLowerCase() === 'action');
    const resolvedActionIndex = actionIndex >= 0 ? actionIndex : headers.length - 1;
    const searchableColumns = headers.map((label, index) => ({ label, index })).filter((c) => c.label && c.label.toLowerCase() !== 'action');

    searchableColumns.forEach((col) => {
        if (sortSelect) {
            const opt = document.createElement('option');
            opt.value = String(col.index);
            opt.textContent = col.label;
            sortSelect.appendChild(opt);
        }
        if (filterCol) {
            const opt = document.createElement('option');
            opt.value = String(col.index);
            opt.textContent = col.label;
            filterCol.appendChild(opt);
        }
    });

    const cellText = (row, index) => (row.children[index]?.textContent || '').trim().toLowerCase();
    const numeric = (text) => {
        const n = parseFloat(text.replace(/[^0-9.-]/g, ''));
        return Number.isNaN(n) ? null : n;
    };
    const filteredRows = () => {
        const q = (searchInput?.value || '').trim().toLowerCase();
        let list = originalOrder.filter((row) => {
            const haystack = (row.textContent || '').toLowerCase();
            if (q && !haystack.includes(q)) return false;
            for (const [idx, val] of columnFilters.entries()) {
                if (!cellText(row, idx).includes(val.toLowerCase())) return false;
            }
            return true;
        });
        if (sortIndex !== null) {
            list = [...list].sort((a, b) => {
                const av = cellText(a, sortIndex);
                const bv = cellText(b, sortIndex);
                const an = numeric(av);
                const bn = numeric(bv);
                let cmp;
                if (an !== null && bn !== null) cmp = an - bn;
                else cmp = av.localeCompare(bv, undefined, { numeric: true, sensitivity: 'base' });
                return sortDir === 'asc' ? cmp : -cmp;
            });
        }
        return list;
    };

    const resetFilters = () => {
        columnFilters.clear();
        if (searchInput) searchInput.value = '';
        sortIndex = null;
        if (sortSelect) sortSelect.value = '';
        page = 0;
        render();
    };

    const renderChips = () => {
        if (!chipsEl) return;
        chipsEl.innerHTML = '';
        const items = [];
        if (searchInput?.value.trim()) items.push({ label: `Search: ${searchInput.value.trim()}`, type: 'search' });
        columnFilters.forEach((value, index) => items.push({ label: `${headers[index]}: ${value}`, type: 'column', index }));
        if (filterCount) {
            filterCount.textContent = String(items.length);
            filterCount.classList.toggle('hidden', items.length === 0);
        }
        if (!items.length) return;
        items.forEach((item) => {
            const chip = document.createElement('span');
            chip.className = 'admin-chip';
            const text = document.createElement('span');
            text.textContent = item.label;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.setAttribute('aria-label', `Remove ${item.label}`);
            remove.innerHTML = '&times;';
            remove.addEventListener('click', () => {
                if (item.type === 'search') { if (searchInput) searchInput.value = ''; }
                else columnFilters.delete(item.index);
                page = 0;
                render();
            });
            chip.append(text, remove);
            chipsEl.appendChild(chip);
        });
        const clearAll = document.createElement('button');
        clearAll.type = 'button';
        clearAll.className = 'inline-flex min-h-[36px] items-center rounded-lg px-2 text-xs font-semibold text-stone-500 underline-offset-2 hover:text-stone-800 hover:underline';
        clearAll.textContent = 'Clear all';
        clearAll.addEventListener('click', resetFilters);
        chipsEl.appendChild(clearAll);
    };

    function render() {
        const list = filteredRows();
        const total = originalOrder.length;
        const pages = Math.max(1, Math.ceil(list.length / length));
        page = Math.min(page, pages - 1);
        const start = page * length;
        const visible = list.slice(start, start + length);
        rows.forEach((row) => { row.style.display = 'none'; });
        visible.forEach((row) => { row.style.display = ''; });
        if (emptyRow) { emptyRow.remove(); emptyRow = null; }
        if (!list.length) {
            emptyRow = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = headers.length;
            td.appendChild(makeEmptyState('No matching records', 'Try changing your search or clearing the filters.', resetFilters));
            emptyRow.appendChild(td);
            table.querySelector('tbody')?.appendChild(emptyRow);
        }
        if (mobileList) {
            mobileList.innerHTML = '';
            if (!visible.length) mobileList.appendChild(makeEmptyState('No matching records', 'Try changing your search or clearing the filters.', resetFilters));
            else visible.forEach((tr) => {
                const card = rowToCard(tr, headers, resolvedActionIndex);
                if (card) mobileList.appendChild(card);
            });
        }
        if (infoEl) infoEl.textContent = list.length === 0 ? 'No records to show' : `Showing ${start + 1}–${Math.min(start + length, list.length)} of ${list.length} records`;
        if (pagerEl) buildPager(pagerEl, { page, pages, recordsDisplay: list.length }, (p) => { page = p; render(); });
        renderChips();
    }

    searchInput?.addEventListener('input', debounce(() => { page = 0; render(); }));
    lengthSelect?.addEventListener('change', () => { length = Number(lengthSelect.value) || 10; page = 0; render(); });
    sortSelect?.addEventListener('change', () => {
        sortIndex = sortSelect.value === '' ? null : Number(sortSelect.value);
        page = 0;
        render();
    });
    sortDirBtn?.addEventListener('click', () => {
        sortDir = sortDir === 'asc' ? 'desc' : 'asc';
        sortDirBtn.textContent = sortDir === 'asc' ? '↑' : '↓';
        sortDirBtn.setAttribute('aria-label', sortDir === 'asc' ? 'Sort ascending' : 'Sort descending');
        if (sortIndex !== null) render();
    });
    const closeFilter = () => filterBackdrop?.classList.remove('is-open');
    filterOpen?.addEventListener('click', () => {
        const first = filterCol?.options[0]?.value;
        if (filterCol && first && !filterCol.value) filterCol.value = first;
        if (filterCol && filterValue && filterCol.value) filterValue.value = columnFilters.get(Number(filterCol.value)) || '';
        filterBackdrop?.classList.add('is-open');
        setTimeout(() => filterValue?.focus(), 40);
    });
    filterClose?.addEventListener('click', closeFilter);
    filterBackdrop?.addEventListener('click', (e) => { if (e.target === filterBackdrop) closeFilter(); });
    filterCol?.addEventListener('change', () => {
        if (filterValue) filterValue.value = columnFilters.get(Number(filterCol.value)) || '';
    });
    const applyFilter = () => {
        if (!filterCol || !filterValue) return;
        const index = Number(filterCol.value);
        const value = filterValue.value.trim();
        if (value) columnFilters.set(index, value); else columnFilters.delete(index);
        page = 0;
        render();
        closeFilter();
    };
    filterApply?.addEventListener('click', applyFilter);
    filterValue?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); applyFilter(); } });
    filterClear?.addEventListener('click', () => { resetFilters(); closeFilter(); });

    render();
    return true;
}

function initCsvExports() {
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-export-csv]');
        if (!button) return;
        const table = document.getElementById(button.dataset.exportCsv);
        if (!table) return;
        const rows = Array.from(table.querySelectorAll('tr')).filter((tr) => tr.querySelectorAll('th, td').length > 1);
        const csv = rows.map((tr) => Array.from(tr.querySelectorAll('th, td')).map((cell) => {
            let value = (cell.innerText || '').replace(/\s+/g, ' ').trim();
            if (cell.querySelector('.admin-chip, button, a.btn')) value = value.replace(/\s*(Edit|View|Delete|Payments|Add Payment|PDF|Make Sale|Email)$/g, '').trim();
            return '"' + value.replace(/"/g, '""') + '"';
        }).join(',')).join('\r\n');
        const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = button.dataset.exportFilename || 'report.csv';
        document.body.appendChild(link);
        link.click();
        setTimeout(() => { URL.revokeObjectURL(link.href); link.remove(); }, 0);
    });
}

function initTables() {
    document.querySelectorAll('[data-admin-table]').forEach((shell) => initDataTableShell(shell));
    document.querySelectorAll('[data-admin-static-table]').forEach((shell) => initStaticTableShell(shell));
}

/* ---------- Shared modern form components ---------- */

function initInlineValidation() {
    if (document.documentElement.dataset.inlineValidationBound === '1') return;
    document.documentElement.dataset.inlineValidationBound = '1';

    const messageFor = (el) => {
        if (el.validity?.valueMissing) {
            if (el.tagName === 'SELECT') return 'Please choose an option.';
            return 'This field is required.';
        }
        if (el.validity?.typeMismatch) return 'Enter a valid value.';
        if (el.validity?.rangeUnderflow || el.validity?.rangeOverflow) return 'Enter a value in the allowed range.';
        return el.validationMessage || 'Please check this field.';
    };
    const wrapperFor = (el) => el.closest('[class~="space-y-1.5"]');
    const showError = (el, message) => {
        el.dataset.clientInvalid = '1';
        el.setAttribute('aria-invalid', 'true');
        el.classList.add('border-red-400', 'focus:border-red-500', 'focus:ring-red-100');
        const p = wrapperFor(el)?.querySelector('[data-client-error]');
        if (p) {
            p.textContent = message;
            p.classList.remove('hidden');
        }
    };
    const clearError = (el) => {
        if (el.dataset.clientInvalid !== '1') return;
        delete el.dataset.clientInvalid;
        const wrap = wrapperFor(el);
        const p = wrap?.querySelector('[data-client-error]');
        if (p) {
            p.textContent = '';
            p.classList.add('hidden');
        }
        const hasServerError = !!wrap?.querySelector('[id$="-error"]');
        if (!hasServerError) {
            el.removeAttribute('aria-invalid');
            el.classList.remove('border-red-400', 'focus:border-red-500', 'focus:ring-red-100');
        }
    };

    document.addEventListener('invalid', (e) => {
        const el = e.target;
        if (!(el instanceof HTMLElement)) return;
        if (el.closest('[data-combobox]') || el.closest('[data-dropzone]')) return;
        e.preventDefault();
        showError(el, messageFor(el));
        el.focus({ preventScroll: true });
        el.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }, true);
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (el instanceof HTMLElement && el.dataset.clientInvalid === '1') clearError(el);
    }, true);
    document.addEventListener('change', (e) => {
        const el = e.target;
        if (el instanceof HTMLElement && el.dataset.clientInvalid === '1' && el.checkValidity()) clearError(el);
    }, true);
}

function initPasswordToggles() {
    if (document.documentElement.dataset.passwordToggleBound === '1') return;
    document.documentElement.dataset.passwordToggleBound = '1';
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-password-toggle]');
        if (!btn) return;
        const input = document.getElementById(btn.dataset.target);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        btn.setAttribute('aria-pressed', String(show));
        btn.querySelector('[data-password-icon="show"]')?.classList.toggle('hidden', show);
        btn.querySelector('[data-password-icon="hide"]')?.classList.toggle('hidden', !show);
    });
}

function initPasswordMatch() {
    if (document.documentElement.dataset.passwordMatchBound === '1') return;
    document.documentElement.dataset.passwordMatchBound = '1';
    const update = (helper) => {
        const source = document.getElementById(helper.dataset.passwordMatch);
        const confirm = document.getElementById(helper.dataset.passwordConfirm);
        if (!source || !confirm) return;
        helper.classList.remove('text-emerald-600', 'text-red-600');
        if (!confirm.value) {
            helper.textContent = '';
            helper.classList.add('hidden');
            return;
        }
        const matches = source.value === confirm.value;
        helper.textContent = matches ? 'Passwords match.' : 'Passwords do not match.';
        helper.classList.remove('hidden');
        helper.classList.add(matches ? 'text-emerald-600' : 'text-red-600');
    };
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (!(el instanceof HTMLInputElement)) return;
        document.querySelectorAll('[data-password-match]').forEach((helper) => {
            if (el.id === helper.dataset.passwordMatch || el.id === helper.dataset.passwordConfirm) update(helper);
        });
    });
    document.querySelectorAll('[data-password-match]').forEach(update);
}

function initEmailNormalize() {
    if (document.documentElement.dataset.emailNormalizeBound === '1') return;
    document.documentElement.dataset.emailNormalizeBound = '1';
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (!(el instanceof HTMLInputElement) || el.dataset.emailNormalize === undefined) return;
        const start = el.selectionStart;
        const lower = el.value.toLowerCase();
        if (lower !== el.value) {
            el.value = lower;
            if (start !== null) el.setSelectionRange(start, start);
        }
    });
    document.addEventListener('blur', (e) => {
        const el = e.target;
        if (el instanceof HTMLInputElement && el.dataset.emailNormalize !== undefined) {
            el.value = el.value.trim().toLowerCase();
        }
    }, true);
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        form.querySelectorAll('[data-email-normalize]').forEach((el) => {
            if (el instanceof HTMLInputElement) el.value = el.value.trim().toLowerCase();
        });
    }, true);
}

function initAuthAutofocus() {
    if (!window.matchMedia || !window.matchMedia('(min-width: 768px)').matches) return;
    const input = document.querySelector('[data-auth-autofocus]');
    if (!(input instanceof HTMLInputElement) || input.value) return;
    setTimeout(() => {
        if (document.activeElement === document.body) input.focus();
    }, 80);
}

function initSettingsPreviews() {
    if (document.documentElement.dataset.settingsPreviewsBound === '1') return;
    document.documentElement.dataset.settingsPreviewsBound = '1';
    const formatCurrencyPreview = (form) => {
        const output = form.querySelector('[data-currency-preview]');
        if (!output) return;
        let currencies = {};
        try { currencies = JSON.parse(form.dataset.currencies || '{}'); } catch (err) { currencies = {}; }
        const id = form.querySelector('input[name="default_currency_id"]')?.value;
        const position = form.querySelector('select[name="default_currency_position"]')?.value || 'prefix';
        const currency = currencies[id];
        if (!currency) { output.textContent = '—'; return; }
        const number = '1' + (currency.thousands || ',') + '234' + (currency.decimal || '.') + '56';
        const symbol = currency.symbol || '';
        output.textContent = position === 'suffix' ? number + symbol : symbol + number;
    };
    const updateCompany = (form) => {
        ['company_name', 'company_address', 'company_phone', 'company_email'].forEach((field) => {
            const input = form.querySelector('[name="' + field + '"]');
            const output = form.querySelector('[data-company-preview="' + field + '"]');
            if (!input || !output) return;
            const value = (input.value || '').trim();
            output.textContent = value || '—';
        });
        const logoInput = form.querySelector('[data-logo-input]');
        const logoPreview = form.querySelector('[data-logo-preview]');
        const logoPlaceholder = form.querySelector('[data-logo-placeholder]');
        const logoFile = logoInput && logoInput.files ? logoInput.files[0] : null;
        if (logoPreview && logoFile && logoFile.type.startsWith('image/')) {
            if (logoPreview.dataset.objectUrl) URL.revokeObjectURL(logoPreview.dataset.objectUrl);
            const objectUrl = URL.createObjectURL(logoFile);
            logoPreview.dataset.objectUrl = objectUrl;
            logoPreview.src = objectUrl;
            logoPreview.classList.remove('hidden');
            logoPlaceholder?.classList.add('hidden');
        }
    };
    const updateUnit = (form) => {
        const output = form.querySelector('[data-unit-preview-output]');
        if (!output) return;
        let bases = {};
        try { bases = JSON.parse(form.dataset.baseUnits || '{}'); } catch (err) { bases = {}; }
        const val = (name) => {
            const el = form.querySelector('[name="' + name + '"]');
            return el ? el.value : '';
        };
        const short = (val('short_name') || val('name') || 'unit').trim() || 'unit';
        const operator = val('operator');
        const operationValue = parseFloat(val('operation_value'));
        const conversionFactor = parseFloat(val('conversion_factor'));
        let factor = 1;
        if (Number.isFinite(conversionFactor) && conversionFactor > 0) {
            factor = conversionFactor;
        } else if (operator === '/' && Number.isFinite(operationValue) && operationValue > 0) {
            factor = 1 / operationValue;
        } else if (Number.isFinite(operationValue) && operationValue > 0) {
            factor = operationValue;
        }
        const baseId = val('base_unit_id');
        const base = baseId && bases[baseId] ? bases[baseId] : 'base unit';
        const factorText = String(Math.round(factor * 1000000) / 1000000);
        output.textContent = '1 ' + short + ' = ' + factorText + ' ' + base;
    };
    const updateAll = () => {
        document.querySelectorAll('[data-currency-settings-form]').forEach(formatCurrencyPreview);
        document.querySelectorAll('[data-company-preview-form]').forEach(updateCompany);
        document.querySelectorAll('[data-unit-preview]').forEach(updateUnit);
    };
    const handle = (e) => {
        const el = e.target;
        if (!(el instanceof HTMLElement)) return;
        const currencyForm = el.closest('[data-currency-settings-form]');
        if (currencyForm) formatCurrencyPreview(currencyForm);
        const companyForm = el.closest('[data-company-preview-form]');
        if (companyForm) updateCompany(companyForm);
        const unitForm = el.closest('[data-unit-preview]');
        if (unitForm) updateUnit(unitForm);
    };
    document.addEventListener('input', handle);
    document.addEventListener('change', handle);
    updateAll();
}

function initCurrencyInputs() {
    const boundForms = new WeakSet();
    const separators = (input) => ({
        symbol: input.dataset.symbol || '₱',
        thousands: input.dataset.thousands || ',',
        decimal: input.dataset.decimal || '.',
    });
    const parseValue = (input) => {
        const raw = (input.value || '').trim();
        if (raw === '') return null;
        const { symbol, thousands, decimal } = separators(input);
        let s = raw.split(symbol).join('').replace(/\s/g, '');
        if (thousands && thousands !== decimal) s = s.split(thousands).join('');
        if (decimal !== '.') s = s.replace(decimal, '.');
        s = s.replace(/[^0-9.-]/g, '');
        if (s === '' || s === '-' || s === '.') return null;
        const n = parseFloat(s);
        return Number.isNaN(n) ? null : n;
    };
    const formatValue = (n, input) => {
        if (n === null || Number.isNaN(n)) return '';
        const { thousands, decimal } = separators(input);
        const fixed = Math.abs(n).toFixed(2);
        const [intPart, decPart] = fixed.split('.');
        const grouped = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, thousands);
        return (n < 0 ? '-' : '') + grouped + decimal + decPart;
    };
    const formatTyping = (input) => {
        const { thousands, decimal } = separators(input);
        let s = input.value.replace(/[^0-9.,]/g, '');
        s = decimal === '.' ? s.replace(/,/g, '') : s.replace(/\./g, '');
        const parts = s.split(decimal);
        const intRaw = (parts[0] || '').replace(/^0+(?=\d)/, '');
        const intPart = intRaw.replace(/\B(?=(\d{3})+(?!\d))/g, thousands);
        const decPart = parts.length > 1 ? parts.slice(1).join('').slice(0, 2) : null;
        input.value = decPart === null ? intPart : intPart + decimal + decPart;
    };
    const bind = (input) => {
        if (!(input instanceof HTMLInputElement) || input.dataset.currencyBound === '1') return;
        input.dataset.currencyBound = '1';
        input.addEventListener('input', () => formatTyping(input));
        input.addEventListener('blur', () => {
            const n = parseValue(input);
            input.value = n === null ? '' : formatValue(n, input);
        });
        input.addEventListener('focus', () => {
            const n = parseValue(input);
            if (n !== null) input.value = n.toFixed(2).replace('.', separators(input).decimal);
            requestAnimationFrame(() => input.select());
        });
        const form = input.form;
        if (form && !boundForms.has(form)) {
            boundForms.add(form);
            form.addEventListener('submit', () => {
                form.querySelectorAll('[data-currency-input]').forEach((el) => {
                    if (el.disabled) return;
                    const n = parseValue(el);
                    el.value = n === null ? '' : String(n);
                });
            }, true);
        }
    };
    document.querySelectorAll('[data-currency-input]').forEach(bind);
    window.jadeBindCurrencyInputs = () => document.querySelectorAll('[data-currency-input]').forEach(bind);
    window.jadeSetCurrencyInput = (target, raw) => {
        const input = typeof target === 'string' ? document.querySelector(target) : target;
        if (!(input instanceof HTMLInputElement)) return;
        if (input.dataset.currencyInput === undefined) {
            input.value = raw ?? '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        const n = raw === null || raw === undefined || raw === '' ? null : parseFloat(String(raw).replace(/[^0-9.-]/g, ''));
        input.value = n === null || Number.isNaN(n) ? '' : formatValue(n, input);
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };
    window.jadeGetCurrencyNumber = (target) => {
        const input = typeof target === 'string' ? document.querySelector(target) : target;
        if (!(input instanceof HTMLInputElement)) return null;
        return parseValue(input);
    };
}

function initFillButtons() {
    if (document.documentElement.dataset.fillButtonsBound === '1') return;
    document.documentElement.dataset.fillButtonsBound = '1';
    document.addEventListener('click', (e) => {
        const cartBtn = e.target.closest('[data-fill-cart-total]');
        if (cartBtn) {
            const form = cartBtn.closest('form');
            const total = form?.querySelector('input[name="total_amount"]')?.value;
            const target = cartBtn.dataset.fillTarget
                ? document.querySelector(cartBtn.dataset.fillTarget)
                : form?.querySelector('input[name="paid_amount"], input[name="amount"]');
            if (target) {
                window.jadeSetCurrencyInput(target, total);
                target.focus();
            }
            return;
        }
        const amountBtn = e.target.closest('[data-fill-amount]');
        if (amountBtn) {
            const target = amountBtn.dataset.fillTarget
                ? document.querySelector(amountBtn.dataset.fillTarget)
                : amountBtn.closest('form')?.querySelector('input[name="amount"]');
            if (target) {
                window.jadeSetCurrencyInput(target, amountBtn.dataset.fillAmount);
                target.focus();
            }
        }
    });
}

function initComboboxes() {
    const closeAll = (except = null) => {
        document.querySelectorAll('[data-combobox]').forEach((root) => {
            if (root === except) return;
            root.querySelector('[data-combobox-panel]')?.classList.add('hidden');
            root.querySelector('[data-combobox-panel]')?.classList.remove('flex');
            root.querySelector('[data-combobox-backdrop]')?.classList.add('hidden');
            root.querySelector('[data-combobox-toggle]')?.setAttribute('aria-expanded', 'false');
            root.dataset.comboboxOpen = '0';
        });
    };
    const setError = (root, message) => {
        const trigger = root.querySelector('[data-combobox-toggle]');
        const hidden = root.querySelector('[data-combobox-value]');
        const err = root.querySelector('[data-client-error]');
        if (!trigger || !hidden) return;
        if (message) {
            hidden.dataset.clientInvalid = '1';
            trigger.setAttribute('aria-invalid', 'true');
            trigger.classList.add('border-red-400', 'focus:border-red-500', 'focus:ring-red-100');
            if (err) { err.textContent = message; err.classList.remove('hidden'); }
        } else {
            delete hidden.dataset.clientInvalid;
            const hasServerError = !!root.querySelector('[id$="-error"]');
            if (!hasServerError) {
                trigger.removeAttribute('aria-invalid');
                trigger.classList.remove('border-red-400', 'focus:border-red-500', 'focus:ring-red-100');
            }
            if (err) { err.textContent = ''; err.classList.add('hidden'); }
        }
    };
    const visibleOptions = (root) => Array.from(root.querySelectorAll('[data-combobox-option]')).filter((o) => !o.classList.contains('hidden'));
    const highlight = (root, index) => {
        const opts = visibleOptions(root);
        opts.forEach((o, i) => {
            o.classList.toggle('bg-stone-100', i === index);
            if (i === index) o.setAttribute('data-highlighted', '1'); else o.removeAttribute('data-highlighted');
        });
        root.dataset.comboboxIndex = String(index);
        if (index >= 0 && opts[index]) opts[index].scrollIntoView({ block: 'nearest' });
    };
    const choose = (root, option) => {
        if (!option) return;
        const hidden = root.querySelector('[data-combobox-value]');
        const label = root.querySelector('[data-combobox-label]');
        const trigger = root.querySelector('[data-combobox-toggle]');
        hidden.value = option.dataset.value || '';
        label.textContent = option.dataset.label || '';
        trigger.classList.remove('text-stone-400');
        trigger.classList.add('text-stone-900');
        root.querySelectorAll('[data-combobox-option]').forEach((o) => {
            const selected = o === option;
            o.setAttribute('aria-selected', selected ? 'true' : 'false');
            o.classList.toggle('bg-emerald-50', selected);
            o.classList.toggle('font-semibold', selected);
            o.classList.toggle('text-emerald-800', selected);
            o.classList.toggle('text-stone-700', !selected);
            o.querySelector('[data-combobox-check]')?.classList.toggle('invisible', !selected);
        });
        setError(root, '');
        hidden.dispatchEvent(new Event('change', { bubbles: true }));
        closeAll();
        trigger.focus();
    };
    const filter = (root, query) => {
        const q = (query || '').trim().toLowerCase();
        let shown = 0;
        root.querySelectorAll('[data-combobox-option]').forEach((opt) => {
            const haystack = ((opt.dataset.label || '') + ' ' + (opt.dataset.subtitle || '') + ' ' + (opt.textContent || '')).toLowerCase();
            const match = !q || haystack.includes(q);
            opt.classList.toggle('hidden', !match);
            if (match) shown += 1;
        });
        root.querySelector('[data-combobox-empty]')?.classList.toggle('hidden', shown > 0);
        highlight(root, -1);
    };
    const open = (root) => {
        closeAll(root);
        const panel = root.querySelector('[data-combobox-panel]');
        const backdrop = root.querySelector('[data-combobox-backdrop]');
        const search = root.querySelector('[data-combobox-search]');
        panel?.classList.remove('hidden');
        panel?.classList.add('flex');
        backdrop?.classList.remove('hidden');
        root.querySelector('[data-combobox-toggle]')?.setAttribute('aria-expanded', 'true');
        root.dataset.comboboxOpen = '1';
        if (search) search.value = '';
        filter(root, '');
        setTimeout(() => search?.focus(), 30);
    };
    document.querySelectorAll('[data-combobox]').forEach((root) => {
        if (root.dataset.comboboxBound === '1') return;
        root.dataset.comboboxBound = '1';
        const trigger = root.querySelector('[data-combobox-toggle]');
        const search = root.querySelector('[data-combobox-search]');
        trigger?.addEventListener('click', (e) => {
            e.stopPropagation();
            if (root.dataset.comboboxOpen === '1') closeAll(); else open(root);
        });
        trigger?.addEventListener('keydown', (e) => {
            if (['ArrowDown', 'Enter', ' '].includes(e.key)) {
                e.preventDefault();
                open(root);
            }
        });
        root.querySelector('[data-combobox-backdrop]')?.addEventListener('click', () => closeAll());
        root.querySelector('[data-combobox-close]')?.addEventListener('click', () => { closeAll(); trigger?.focus(); });
        search?.addEventListener('input', () => filter(root, search.value));
        search?.addEventListener('keydown', (e) => {
            const opts = visibleOptions(root);
            const current = Number(root.dataset.comboboxIndex || -1);
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                highlight(root, opts.length ? (current + 1) % opts.length : -1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                highlight(root, opts.length ? (current <= 0 ? opts.length - 1 : current - 1) : -1);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const pick = opts[current >= 0 ? current : 0];
                if (pick) choose(root, pick);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeAll();
                trigger?.focus();
            }
        });
        root.querySelectorAll('[data-combobox-option]').forEach((opt) => {
            opt.addEventListener('click', () => choose(root, opt));
        });
    });
    if (document.documentElement.dataset.comboboxDocBound !== '1') {
        document.documentElement.dataset.comboboxDocBound = '1';
        document.addEventListener('click', (e) => {
            if (e.target.closest('[data-combobox]')) return;
            closeAll();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeAll();
        });
        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            let firstInvalid = null;
            form.querySelectorAll('[data-combobox]').forEach((root) => {
                if (root.dataset.comboboxRequired !== '1') return;
                if (root.closest('[data-step]')?.classList.contains('hidden')) return;
                const hidden = root.querySelector('[data-combobox-value]');
                if (hidden && hidden.value.trim() === '') {
                    const label = root.querySelector('label')?.textContent.replace('*', '').trim() || 'an option';
                    setError(root, `Please select ${label}.`);
                    if (!firstInvalid) firstInvalid = root;
                }
            });
            if (firstInvalid) {
                e.preventDefault();
                e.stopImmediatePropagation();
                firstInvalid.querySelector('[data-combobox-toggle]')?.focus();
                firstInvalid.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        }, true);
    }
    window.jadeInitComboboxes = initComboboxes;
}

function initSteppers() {
    document.querySelectorAll('[data-stepper]').forEach((root) => {
        if (root.dataset.stepperBound === '1') return;
        root.dataset.stepperBound = '1';
        const bar = root.querySelector('[data-step-bar]');
        const steps = Array.from(root.querySelectorAll('[data-step]'));
        if (!steps.length) return;
        const buttons = Array.from((bar || root).querySelectorAll('[data-step-target]'));
        let active = Number(bar?.dataset.stepActive || 1);
        const errorStep = steps.find((s) => s.querySelector('[aria-invalid="true"], [id$="-error"]'));
        if (errorStep) active = Number(errorStep.dataset.step);

        const validate = (stepEl) => {
            const controls = Array.from(stepEl.querySelectorAll('input, select, textarea')).filter((el) => !el.disabled && el.type !== 'hidden' && el.type !== 'file' && !el.closest('[data-combobox]') && !el.closest('[data-dropzone]'));
            for (const el of controls) {
                if (!el.checkValidity()) {
                    el.reportValidity();
                    el.focus();
                    el.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    return false;
                }
            }
            for (const rootCb of stepEl.querySelectorAll('[data-combobox-required="1"]')) {
                const hidden = rootCb.querySelector('[data-combobox-value]');
                if (hidden && hidden.value.trim() === '') {
                    const err = rootCb.querySelector('[data-client-error]');
                    const label = rootCb.querySelector('label')?.textContent.replace('*', '').trim() || 'an option';
                    if (err) { err.textContent = `Please select ${label}.`; err.classList.remove('hidden'); }
                    rootCb.querySelector('[data-combobox-toggle]')?.setAttribute('aria-invalid', 'true');
                    rootCb.querySelector('[data-combobox-toggle]')?.focus();
                    rootCb.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    return false;
                }
            }
            return true;
        };
        const show = (n) => {
            active = Math.min(Math.max(Number(n) || 1, 1), steps.length);
            steps.forEach((s) => s.classList.toggle('hidden', Number(s.dataset.step) !== active));
            buttons.forEach((b) => {
                const target = Number(b.dataset.stepTarget);
                const isActive = target === active;
                const isDone = target < active;
                b.classList.toggle('bg-emerald-50', isActive);
                b.classList.toggle('text-emerald-800', isActive);
                b.classList.toggle('text-stone-500', !isActive);
                if (isActive) b.setAttribute('aria-current', 'step'); else b.removeAttribute('aria-current');
                const dot = b.querySelector('[data-step-dot]');
                if (dot) {
                    dot.classList.toggle('border-emerald-600', isActive || isDone);
                    dot.classList.toggle('bg-emerald-600', isActive || isDone);
                    dot.classList.toggle('text-white', isActive || isDone);
                    dot.classList.toggle('border-stone-300', !isActive && !isDone);
                    dot.classList.toggle('bg-white', !isActive && !isDone);
                    dot.classList.toggle('text-stone-600', !isActive && !isDone);
                }
            });
            if (bar) bar.dataset.stepActive = String(active);
            if (bar) bar.scrollIntoView({ block: 'nearest' });
        };
        buttons.forEach((b) => b.addEventListener('click', () => {
            const target = Number(b.dataset.stepTarget);
            if (target > active) {
                for (let s = active; s < target; s += 1) {
                    const stepEl = steps.find((el) => Number(el.dataset.step) === s);
                    if (stepEl && !validate(stepEl)) return;
                }
            }
            show(target);
        }));
        root.querySelectorAll('[data-step-next]').forEach((b) => b.addEventListener('click', () => {
            const current = steps.find((s) => Number(s.dataset.step) === active);
            if (current && validate(current) && active < steps.length) show(active + 1);
        }));
        root.querySelectorAll('[data-step-prev]').forEach((b) => b.addEventListener('click', () => {
            if (active > 1) show(active - 1);
        }));
        show(active);
    });
}

function initDropzones() {
    if (document.documentElement.dataset.dropzoneDocBound === '1') return;
    document.documentElement.dataset.dropzoneDocBound = '1';
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const showError = (root, msg) => {
        const el = root.querySelector('[data-dropzone-error]');
        if (!el) return;
        el.textContent = msg || '';
        el.classList.toggle('hidden', !msg);
    };
    const bindAvatar = (root) => {
        const inputEl = root.querySelector('[data-dropzone-input]');
        const itemsEl = root.querySelector('[data-dropzone-items]');
        const preview = root.querySelector('[data-dropzone-preview]');
        const placeholder = root.querySelector('[data-dropzone-placeholder]');
        const removeBtn = root.querySelector('[data-dropzone-remove]');
        const existing = root.dataset.existingAvatar || '';
        const fieldName = root.dataset.fieldName || 'image';
        const maxSize = Number(root.dataset.maxSize || 1024) * 1024;
        let previewUrl = null;
        const setPreview = (url) => {
            if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = null; }
            if (url) {
                preview.src = url;
                preview.classList.remove('hidden');
                placeholder.classList.add('hidden');
            } else if (existing) {
                preview.src = existing;
                preview.classList.remove('hidden');
                placeholder.classList.add('hidden');
            } else {
                preview.removeAttribute('src');
                preview.classList.add('hidden');
                placeholder.classList.remove('hidden');
            }
            removeBtn?.classList.toggle('hidden', !itemsEl.querySelector('input[type="hidden"]'));
        };
        const upload = async (file) => {
            showError(root, '');
            const allowed = (root.dataset.accept || '').split(',').map((s) => s.trim()).filter(Boolean);
            if (allowed.length && file.type && !allowed.includes(file.type)) {
                showError(root, 'Choose a JPG, PNG or WebP image.');
                return;
            }
            if (file.size > maxSize) {
                showError(root, `Image must be ${Math.round(maxSize / 1024 / 1024 * 10) / 10} MB or smaller.`);
                return;
            }
            const fd = new FormData();
            fd.append(fieldName, file);
            try {
                const res = await fetch(root.dataset.uploadUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
                    body: fd,
                });
                if (!res.ok) throw new Error('Upload failed');
                const folder = (await res.text()).trim();
                if (!folder) throw new Error('Upload failed');
                itemsEl.querySelectorAll('input[data-dropzone-folder]').forEach((i) => i.remove());
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = fieldName;
                hidden.value = folder;
                hidden.dataset.dropzoneFolder = '1';
                itemsEl.appendChild(hidden);
                previewUrl = URL.createObjectURL(file);
                setPreview(previewUrl);
            } catch (err) {
                showError(root, 'The image could not be uploaded. Try again.');
            }
        };
        inputEl?.addEventListener('change', () => {
            const file = inputEl.files?.[0];
            if (file) upload(file);
            inputEl.value = '';
        });
        removeBtn?.addEventListener('click', async () => {
            const hidden = itemsEl.querySelector('input[data-dropzone-folder]');
            if (!hidden) {
                setPreview(null);
                return;
            }
            const folder = hidden.value;
            showError(root, '');
            removeBtn.disabled = true;
            try {
                const res = await fetch(root.dataset.deleteUrl, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json', 'Content-Type': 'text/plain' },
                    body: folder,
                });
                if (!res.ok) throw new Error('Delete failed');
                hidden.remove();
                setPreview(null);
            } catch (err) {
                showError(root, 'The image could not be removed. Try again.');
            } finally {
                removeBtn.disabled = false;
            }
        });
        setPreview(null);
    };
    const bindGallery = (root) => {
        const inputEl = root.querySelector('[data-dropzone-input]');
        const itemsEl = root.querySelector('[data-dropzone-items]');
        const area = root.querySelector('[data-dropzone-area]');
        const maxFiles = Number(root.dataset.maxFiles || 3);
        const maxSize = Number(root.dataset.maxSize || 1024) * 1024;
        const fieldName = root.dataset.fieldName || 'document[]';
        const countEl = root.querySelector('[data-dropzone-count]');
        const updateCount = () => {
            const count = itemsEl.querySelectorAll('[data-dropzone-item]').length;
            if (countEl) countEl.textContent = `${count} of ${maxFiles} images selected.`;
        };
        const addItem = (name, url, existing = false) => {
            const item = document.createElement('div');
            item.className = 'relative overflow-hidden rounded-xl border border-stone-200 bg-stone-50';
            item.dataset.dropzoneItem = '1';
            if (existing) item.dataset.existing = '1';
            const hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = fieldName; hidden.value = name;
            const img = document.createElement('img');
            img.src = url; img.alt = 'Product image'; img.className = 'aspect-square w-full object-cover';
            const btn = document.createElement('button');
            btn.type = 'button'; btn.dataset.dropzoneRemove = '1';
            btn.className = 'absolute right-2 top-2 inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/95 text-stone-700 shadow hover:bg-white';
            btn.setAttribute('aria-label', 'Remove image');
            btn.innerHTML = '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>';
            item.append(hidden, img, btn);
            itemsEl.appendChild(item);
            updateCount();
        };
        const uploadFiles = async (files) => {
            showError(root, '');
            const list = Array.from(files || []);
            if (!list.length) return;
            const current = itemsEl.querySelectorAll('[data-dropzone-item]').length;
            if (current + list.length > maxFiles) {
                showError(root, `You can upload up to ${maxFiles} images.`);
                return;
            }
            const allowed = (root.dataset.accept || '').split(',').map((s) => s.trim()).filter(Boolean);
            for (const file of list) {
                if (allowed.length && file.type && !allowed.includes(file.type)) {
                    showError(root, 'Choose JPG, PNG or WebP images only.');
                    continue;
                }
                if (file.size > maxSize) {
                    showError(root, `${file.name} is larger than ${Math.round(maxSize / 1024 / 1024 * 10) / 10} MB.`);
                    continue;
                }
                const fd = new FormData();
                fd.append('file', file);
                try {
                    const res = await fetch(root.dataset.uploadUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
                        body: fd,
                    });
                    if (!res.ok) throw new Error('Upload failed');
                    const data = await res.json();
                    addItem(data.name, URL.createObjectURL(file), false);
                } catch (err) {
                    showError(root, `Could not upload ${file.name}. Try again.`);
                }
            }
        };
        inputEl?.addEventListener('change', () => {
            uploadFiles(inputEl.files);
            inputEl.value = '';
        });
        itemsEl?.addEventListener('click', async (e) => {
            const btn = e.target.closest('[data-dropzone-remove]');
            if (!btn) return;
            const item = btn.closest('[data-dropzone-item]');
            if (!item) return;
            const hidden = item.querySelector('input[type="hidden"]');
            if (item.dataset.existing !== '1' && hidden) {
                showError(root, '');
                btn.disabled = true;
                const fd = new FormData(); fd.append('file_name', hidden.value);
                try {
                    const res = await fetch(root.dataset.deleteUrl, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json' },
                        body: fd,
                    });
                    if (!res.ok) throw new Error('Delete failed');
                } catch (err) {
                    btn.disabled = false;
                    showError(root, 'The image could not be removed. Try again.');
                    return;
                }
            }
            const img = item.querySelector('img');
            if (img?.src?.startsWith('blob:')) URL.revokeObjectURL(img.src);
            item.remove();
            updateCount();
        });
        if (area) {
            area.addEventListener('dragover', (e) => { e.preventDefault(); area.classList.add('border-emerald-500', 'bg-emerald-50'); });
            area.addEventListener('dragleave', () => area.classList.remove('border-emerald-500', 'bg-emerald-50'));
            area.addEventListener('drop', (e) => {
                e.preventDefault();
                area.classList.remove('border-emerald-500', 'bg-emerald-50');
                uploadFiles(e.dataTransfer?.files);
            });
        }
        updateCount();
    };
    document.querySelectorAll('[data-dropzone]').forEach((root) => {
        if (root.dataset.dropzoneBound === '1') return;
        root.dataset.dropzoneBound = '1';
        if (root.dataset.dropzoneVariant === 'avatar') bindAvatar(root); else bindGallery(root);
    });
    window.jadeInitDropzones = initDropzones;
}

function initDrawers() {
    if (document.documentElement.dataset.drawersBound === '1') return;
    document.documentElement.dataset.drawersBound = '1';
    const lastFocus = new WeakMap();
    const openRoots = () => Array.from(document.querySelectorAll('[data-drawer-root]:not([hidden])'));
    const lock = () => {
        document.body.style.overflow = openRoots().length ? 'hidden' : '';
    };
    const open = (root) => {
        if (!root) return;
        lastFocus.set(root, document.activeElement);
        root.hidden = false;
        lock();
        requestAnimationFrame(() => root.classList.add('is-open'));
        setTimeout(() => {
            const panel = root.querySelector('[data-drawer-panel]');
            const focusable = panel?.querySelector('[data-autofocus]') || panel?.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled]), a[href]');
            focusable?.focus();
        }, 80);
    };
    const close = (root, navigate = true) => {
        if (!root) return;
        const dismissUrl = root.dataset.drawerDismissUrl;
        if (navigate && dismissUrl) {
            window.location.href = dismissUrl;
            return;
        }
        root.classList.remove('is-open');
        setTimeout(() => { root.hidden = true; lock(); }, 210);
        lock();
        lastFocus.get(root)?.focus?.();
    };
    window.jadeOpenDrawer = (target) => open(typeof target === 'string' ? document.querySelector(target) : target);
    window.jadeCloseDrawer = (target, navigate = false) => close(typeof target === 'string' ? document.querySelector(target) : target, navigate);

    document.addEventListener('click', (e) => {
        const toggle = e.target.closest('[data-toggle="drawer"][data-target]');
        if (toggle) {
            const target = document.querySelector(toggle.dataset.target);
            if (target) {
                e.preventDefault();
                open(target);
            }
            return;
        }
        const inline = e.target.closest('[data-inline-edit]');
        if (inline) {
            const target = document.querySelector(inline.dataset.inlineEdit);
            if (target) {
                e.preventDefault();
                const form = target.querySelector('form');
                if (form && inline.dataset.action) form.setAttribute('action', inline.dataset.action);
                if (inline.dataset.title) {
                    const titleEl = target.querySelector('[data-drawer-title]');
                    if (titleEl) titleEl.textContent = inline.dataset.title;
                }
                if (inline.dataset.fillLabel !== undefined) {
                    const labelEl = target.querySelector('[data-drawer-fill-label]');
                    if (labelEl) labelEl.textContent = inline.dataset.fillLabel;
                }
                if (inline.dataset.fill) {
                    try {
                        const values = JSON.parse(inline.dataset.fill);
                        Object.entries(values).forEach(([name, value]) => {
                            if (!form) return;
                            const field = form.querySelector(`[name="${name}"]`);
                            if (!field) return;
                            if (field.dataset.currencyInput !== undefined) {
                                window.jadeSetCurrencyInput(field, value);
                            } else {
                                field.value = value === null || value === undefined ? '' : String(value);
                                field.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                        });
                    } catch (err) { /* ignore malformed fill data */ }
                }
                open(target);
            }
            return;
        }
        const closeBtn = e.target.closest('[data-drawer-close]');
        if (closeBtn) {
            if (closeBtn.tagName === 'A' && closeBtn.getAttribute('href')) return;
            const root = closeBtn.closest('[data-drawer-root]');
            if (root) close(root, true);
            return;
        }
        const backdrop = e.target.closest('[data-drawer-backdrop]');
        if (backdrop) {
            const root = backdrop.closest('[data-drawer-root]');
            if (root) close(root, true);
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        const roots = openRoots().filter((r) => r.classList.contains('is-open'));
        if (!roots.length) return;
        const root = roots[roots.length - 1];
        if (root.querySelector('[data-combobox-panel]:not(.hidden)')) return;
        e.preventDefault();
        close(root, true);
    });
    document.querySelectorAll('[data-drawer-root]').forEach((root) => {
        if (root.hidden) {
            root.classList.remove('is-open');
        } else {
            root.classList.add('is-open');
            lock();
            if (window.matchMedia && window.matchMedia('(min-width: 768px)').matches) {
                setTimeout(() => {
                    const focusable = root.querySelector('[data-drawer-panel] [data-autofocus]') || root.querySelector('[data-drawer-panel] input:not([type="hidden"]):not([disabled]), [data-drawer-panel] select:not([disabled]), [data-drawer-panel] textarea:not([disabled])');
                    if (focusable && document.activeElement === document.body) focusable.focus();
                }, 60);
            }
        }
    });
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (!(el instanceof HTMLInputElement)) return;
        if (el.dataset.uppercase !== undefined) {
            const start = el.selectionStart;
            el.value = el.value.toUpperCase();
            if (start !== null) el.setSelectionRange(start, start);
        }
    });
    document.addEventListener('click', (e) => {
        const preset = e.target.closest('[data-currency-preset]');
        if (!preset) return;
        const form = preset.closest('[data-currency-form]');
        if (!form) return;
        const thousand = form.querySelector('[name="thousand_separator"]');
        const decimal = form.querySelector('[name="decimal_separator"]');
        if (thousand) { thousand.value = preset.dataset.thousand || ','; thousand.dispatchEvent(new Event('input', { bubbles: true })); }
        if (decimal) { decimal.value = preset.dataset.decimal || '.'; decimal.dispatchEvent(new Event('input', { bubbles: true })); }
    });
    document.querySelectorAll('[data-currency-form]').forEach((form) => {
        const preview = form.querySelector('[data-currency-preview]');
        if (!preview) return;
        const update = () => {
            const symbol = form.querySelector('[name="symbol"]')?.value || '₱';
            const thousand = form.querySelector('[name="thousand_separator"]')?.value ?? ',';
            const decimal = form.querySelector('[name="decimal_separator"]')?.value ?? '.';
            const dec = decimal === '' ? '.' : decimal;
            const sample = (size) => size.toLocaleString('en-US').replace(/,/g, thousand === '' ? ' ' : thousand) + dec + '56';
            preview.textContent = symbol + sample(1234) + '  ·  ' + sample(1234) + symbol;
        };
        form.addEventListener('input', update);
        update();
    });
}

function initFormShortcuts() {
    if (document.documentElement.dataset.formShortcutsBound === '1') return;
    document.documentElement.dataset.formShortcutsBound = '1';
    const adminFormFor = (el) => {
        const form = el?.closest?.('form');
        if (form && form.closest('main, [data-drawer-root], [data-modal]')) return form;
        return null;
    };
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-set-today]');
        if (!btn) return;
        const input = btn.dataset.setToday ? document.querySelector(btn.dataset.setToday) : btn.closest('div')?.querySelector('input[type="date"]');
        if (!(input instanceof HTMLInputElement)) return;
        const now = new Date();
        const local = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        input.value = local;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    document.addEventListener('keydown', (e) => {
        const mod = e.ctrlKey || e.metaKey;
        if (mod && (e.key.toLowerCase() === 's' || e.key === 'Enter')) {
            const form = adminFormFor(document.activeElement) || document.querySelector('[data-drawer-root].is-open form') || document.querySelector('main form[data-guard-unsaved]') || document.querySelector('main form[data-admin-form]');
            if (!form || form.dataset.confirm) return;
            e.preventDefault();
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            return;
        }
        if (e.key !== 'Enter' || mod || e.altKey || e.shiftKey || e.isComposing) return;
        const target = e.target;
        if (!(target instanceof HTMLInputElement)) return;
        if (['textarea', 'button', 'submit', 'checkbox', 'radio', 'file', 'search', 'date', 'datetime-local', 'month', 'week', 'time', 'color', 'range'].includes(target.type)) return;
        if (target.closest('[data-combobox]') || target.id === 'product-search' || target.closest('[data-enter-submit]')) return;
        const form = adminFormFor(target);
        if (!form || form.id === 'login' || form.dataset.enterSubmit !== undefined) return;
        if (form.hasAttribute('wire:submit') || form.hasAttribute('wire:submit.prevent') || form.querySelector('[wire\\:submit]')) return;
        const controls = Array.from(form.querySelectorAll('input, select, textarea')).filter((el) => !el.disabled && el.type !== 'hidden' && el.type !== 'file' && el.tabIndex !== -1 && el.offsetParent !== null && !el.closest('[data-combobox]') && !el.closest('[data-dropzone]'));
        const idx = controls.indexOf(target);
        if (idx === -1) return;
        const next = controls[idx + 1];
        e.preventDefault();
        if (next) {
            next.focus();
            if (next instanceof HTMLInputElement && ['text', 'email', 'tel', 'number', 'password', 'search'].includes(next.type)) next.select?.();
        }
    });
}

function initAdjustmentPreviews() {
    const updateRow = (row) => {
        const stock = parseFloat(row.dataset.stock || '0');
        const qtyEl = row.querySelector('[data-adjustment-qty]');
        const typeEl = row.querySelector('[data-adjustment-type]');
        const resultEl = row.querySelector('[data-adjustment-result]');
        const warnEl = row.querySelector('[data-adjustment-warning]');
        if (!qtyEl || !resultEl) return;
        const qty = parseFloat(qtyEl.value);
        const type = typeEl?.value === 'sub' ? 'sub' : 'add';
        if (!Number.isFinite(qty) || qty < 0) {
            resultEl.textContent = '—';
            resultEl.classList.remove('text-red-700');
            resultEl.classList.add('text-stone-900');
            warnEl?.classList.add('hidden');
            return;
        }
        const result = type === 'sub' ? stock - qty : stock + qty;
        resultEl.textContent = `${stock} → ${result}`;
        const negative = result < 0;
        resultEl.classList.toggle('text-red-700', negative);
        resultEl.classList.toggle('text-stone-900', !negative);
        warnEl?.classList.toggle('hidden', !negative);
    };
    document.addEventListener('input', (e) => {
        const row = e.target.closest?.('[data-adjustment-row]');
        if (row) updateRow(row);
    });
    document.addEventListener('change', (e) => {
        const row = e.target.closest?.('[data-adjustment-row]');
        if (row) updateRow(row);
    });
    document.addEventListener('livewire:initialized', () => {
        document.querySelectorAll('[data-adjustment-row]').forEach(updateRow);
    });
}

function initProductSearchFocus() {
    if (!window.matchMedia || !window.matchMedia('(min-width: 768px)').matches) return;
    if (document.querySelector('[data-drawer-root].is-open, [data-modal]:not(.hidden)')) return;
    const input = document.getElementById('product-search');
    if (input && !input.value) setTimeout(() => { if (document.activeElement === document.body) input.focus(); }, 80);
}

function initProductSearchKeyboard() {
    if (document.documentElement.dataset.productSearchBound === '1') return;
    document.documentElement.dataset.productSearchBound = '1';
    let highlightIndex = -1;
    const links = () => Array.from(document.querySelectorAll('#search-results .product-link'));
    const clearHighlight = () => {
        highlightIndex = -1;
        links().forEach((el) => {
            el.classList.remove('bg-emerald-50');
            el.setAttribute('aria-selected', 'false');
        });
    };
    document.addEventListener('keydown', (e) => {
        const input = e.target;
        if (!(input instanceof HTMLElement) || input.id !== 'product-search') return;
        const items = links();
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!items.length) return;
            e.preventDefault();
            highlightIndex = e.key === 'ArrowDown'
                ? (highlightIndex + 1) % items.length
                : (highlightIndex <= 0 ? items.length - 1 : highlightIndex - 1);
            items.forEach((el, i) => {
                el.classList.toggle('bg-emerald-50', i === highlightIndex);
                el.setAttribute('aria-selected', i === highlightIndex ? 'true' : 'false');
            });
            items[highlightIndex].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter') {
            if (!items.length) return;
            e.preventDefault();
            const pick = items[highlightIndex >= 0 ? highlightIndex : 0];
            pick?.click();
            clearHighlight();
        } else {
            clearHighlight();
        }
    });
    document.addEventListener('click', (e) => {
        if (e.target.closest('#search-results, #product-search, [data-product-search]')) return;
        clearHighlight();
    });
    document.addEventListener('livewire:initialized', clearHighlight);
}

function initLauncher() {
    const root = document.querySelector('[data-launcher-root]');
    if (!root) return;
    const input = root.querySelector('[data-launcher-search]');
    const items = Array.from(root.querySelectorAll('[data-launcher-item]'));
    const groups = Array.from(root.querySelectorAll('[data-launcher-group]'));
    const count = root.querySelector('[data-launcher-count]');
    const empty = root.querySelector('[data-launcher-empty]');
    const clearButtons = Array.from(root.querySelectorAll('[data-launcher-clear]'));
    const total = items.length;

    const apply = () => {
        const raw = input ? input.value.trim() : '';
        const query = raw.toLowerCase();
        let visible = 0;
        items.forEach((item) => {
            const haystack = ((item.dataset.launcherKeywords || '') + ' ' + (item.dataset.launcherLabel || '')).toLowerCase();
            const match = !query || haystack.includes(query);
            item.classList.toggle('hidden', !match);
            if (match) visible += 1;
        });
        groups.forEach((group) => {
            const groupItems = Array.from(group.querySelectorAll('[data-launcher-item]'));
            group.classList.toggle('hidden', !groupItems.some((item) => !item.classList.contains('hidden')));
        });
        if (empty) empty.classList.toggle('hidden', visible > 0);
        if (count) {
            count.textContent = query
                ? `${visible} of ${total} ${total === 1 ? 'module' : 'modules'} match “${raw}”`
                : `${total} ${total === 1 ? 'module' : 'modules'} ready · press / to search`;
        }
        clearButtons.forEach((button) => button.classList.toggle('hidden', !query));
    };

    input?.addEventListener('input', apply);
    clearButtons.forEach((button) => button.addEventListener('click', () => {
        if (input) {
            input.value = '';
            input.focus();
        }
        apply();
    }));
    document.addEventListener('keydown', (e) => {
        const target = e.target;
        const typing = target instanceof HTMLElement && (['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) || target.isContentEditable);
        if (e.key === '/' && input && !typing) {
            e.preventDefault();
            input.focus();
        } else if (e.key === 'Escape' && input && document.activeElement === input && input.value) {
            input.value = '';
            apply();
        }
    });
    apply();
}

function initInboxBadge() {
    const badges = document.querySelectorAll('[data-inbox-pending-badge]');
    if (!badges.length || !('indexedDB' in window)) return;

    let busy = false;
    const render = (count) => {
        const value = Number(count) || 0;
        badges.forEach((badge) => {
            badge.textContent = value > 99 ? '99+' : String(value);
            badge.style.display = value > 0 ? 'inline-flex' : 'none';
        });
    };
    const refresh = () => {
        if (busy) return;
        busy = true;
        let finished = false;
        const finish = () => {
            if (finished) return;
            finished = true;
            busy = false;
        };

        try {
            const request = indexedDB.open('jade_pos_db');
            request.onupgradeneeded = () => {
                try {
                    request.transaction?.abort();
                } catch {
                    // Ignore abort errors; the badge stays hidden.
                }
            };
            request.onerror = () => {
                render(0);
                finish();
            };
            request.onblocked = () => finish();
            request.onsuccess = () => {
                const db = request.result;
                if (!db.objectStoreNames.contains('shared_inbox')) {
                    db.close();
                    render(0);
                    finish();
                    return;
                }
                try {
                    const tx = db.transaction('shared_inbox', 'readonly');
                    const countRequest = tx.objectStore('shared_inbox').index('status').count('pending');
                    countRequest.onsuccess = () => render(countRequest.result);
                    countRequest.onerror = () => render(0);
                    const close = () => {
                        db.close();
                        finish();
                    };
                    tx.oncomplete = close;
                    tx.onerror = close;
                    tx.onabort = close;
                } catch {
                    db.close();
                    render(0);
                    finish();
                }
            };
        } catch {
            render(0);
            finish();
        }
    };

    refresh();
    window.addEventListener('focus', refresh);
    window.addEventListener('jade:inbox-changed', refresh);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') refresh();
    });
}

function initInboxDraftHandoff() {
    const hasBanner = document.querySelector('[data-inbox-draft-banner]');
    const reviewed = document.querySelector('[data-inbox-reviewed]');
    if (!hasBanner && !reviewed) return;
    import('./inbox-handoff.js')
        .then(({ initInboxHandoff: run }) => run())
        .catch((error) => console.warn('[inbox-handoff] Could not load draft helper:', error));
}

ready(() => {
    refreshPosServiceWorker();
    initLauncher();
    initSidebar();
    initInboxBadge();
    initInboxDraftHandoff();
    initToasts();
    initConfirmModal();
    initInlineValidation();
    initPasswordToggles();
    initPasswordMatch();
    initEmailNormalize();
    initSettingsPreviews();
    initCurrencyInputs();
    initFillButtons();
    initComboboxes();
    initSteppers();
    initDropzones();
    initDrawers();
    initAdjustmentPreviews();
    initFormShortcuts();
    initAuthAutofocus();
    initProductSearchFocus();
    initProductSearchKeyboard();
    initForms();
    initUnsavedGuard();
    initModals();
    initCsvExports();
    initTables();
    // Retry for inline Yajra scripts or Livewire navigation that finishes after DOMContentLoaded.
    let attempts = 0;
    const timer = setInterval(() => {
        attempts += 1;
        initTables();
        const pending = Array.from(document.querySelectorAll('[data-admin-table]')).some((shell) => shell.dataset.enhanced !== '1');
        if (!pending || attempts > 40) clearInterval(timer);
    }, 150);
    document.addEventListener('livewire:load', initTables);
    document.addEventListener('livewire:initialized', initTables);
    document.documentElement.classList.add('admin-ready');
});
