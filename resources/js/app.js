/* Backoffice UI behavior — vanilla JS, no CoreUI/Bootstrap runtime. */

const ready = (fn) => {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn, { once: true });
    } else {
        fn();
    }
};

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
        if (e.key === 'Escape') {
            if (!overlay?.classList.contains('hidden')) closeDrawer();
            closeConfirmModal();
        }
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
    const region = document.querySelector('[data-toast-region]');
    window.jadeToast = (message, type = 'success') => {
        if (!region) return;
        const tone = type === 'error' ? 'border-red-200 bg-red-600 text-white' : type === 'warning' ? 'border-amber-300 bg-amber-400 text-stone-950' : 'border-emerald-200 bg-emerald-600 text-white';
        const el = document.createElement('div');
        el.className = `pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border px-4 py-3 text-sm font-semibold shadow-lg ${tone}`;
        el.setAttribute('role', 'status');
        el.innerHTML = `<span class="min-w-0 flex-1 leading-5"></span><button type="button" class="-mr-1 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg hover:bg-black/10" aria-label="Dismiss notification">&times;</button>`;
        el.querySelector('span').textContent = message;
        el.querySelector('button').addEventListener('click', () => el.remove());
        region.prepend(el);
        setTimeout(() => el.remove(), 5200);
    };
}

let pendingConfirmForm = null;
function closeConfirmModal() {
    const modal = document.querySelector('[data-confirm-modal]');
    if (!modal || modal.classList.contains('hidden')) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    pendingConfirmForm = null;
}
function initConfirmModal() {
    const modal = document.querySelector('[data-confirm-modal]');
    if (!modal) return;
    const messageEl = modal.querySelector('[data-confirm-message]');
    const titleEl = modal.querySelector('[data-confirm-title]');
    const acceptEl = modal.querySelector('[data-confirm-accept]');
    const cancelEl = modal.querySelector('[data-confirm-cancel]');

    const open = (form, trigger) => {
        pendingConfirmForm = form;
        titleEl.textContent = trigger?.dataset.confirmTitle || form.dataset.confirmTitle || 'Are you sure?';
        messageEl.textContent = trigger?.dataset.confirm || form.dataset.confirm || 'This action cannot be undone.';
        acceptEl.textContent = trigger?.dataset.confirmLabel || form.dataset.confirmLabel || 'Confirm';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        cancelEl.focus();
    };

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (form.dataset.confirmed === '1') {
            form.dataset.confirmed = '';
            return;
        }
        const message = form.dataset.confirm || e.submitter?.dataset.confirm;
        if (!message) return;
        e.preventDefault();
        open(form, e.submitter);
    }, true);

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-confirm-form]');
        if (!trigger) return;
        const form = document.getElementById(trigger.dataset.confirmForm);
        if (!form) return;
        e.preventDefault();
        open(form, trigger);
    });

    acceptEl?.addEventListener('click', () => {
        const form = pendingConfirmForm;
        if (!form) return closeConfirmModal();
        form.dataset.confirmed = '1';
        form.dataset.confirm = '';
        closeConfirmModal();
        setButtonLoading(form.querySelector('button[type="submit"]'), true);
        if (typeof form.requestSubmit === 'function') {
            const hiddenSubmit = document.createElement('input');
            hiddenSubmit.type = 'hidden';
            hiddenSubmit.name = '_confirmed_submit';
            form.appendChild(hiddenSubmit);
            form.submit();
        } else {
            form.submit();
        }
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
        const methodInput = form.querySelector('input[name="_method"]');
        const isDelete = (methodInput?.value || form.method || '').toLowerCase() === 'delete';
        if (!isDelete) {
            form.setAttribute('data-guard-unsaved', '');
            form.querySelectorAll('[data-unsaved-guard]').forEach((el) => el.remove());
        }
        form.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            if (!form.checkValidity()) return;
            const submitter = e.submitter || form.querySelector('button[type="submit"], button:not([type])');
            if (submitter && !form.dataset.confirm) {
                // Let the browser paint the loading state before navigating.
                submitter.disabled = true;
                submitter.setAttribute('aria-busy', 'true');
                const original = submitter.innerHTML;
                submitter.dataset.originalHtml = original;
                if (!submitter.dataset.noLoading) {
                    submitter.innerHTML = '<span class="inline-block h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true"></span><span>Saving…</span>';
                }
                setTimeout(() => {
                    // Restore if the browser blocks navigation (HTML validation edge cases).
                    if (document.visibilityState === 'visible' && submitter.dataset.originalHtml) {
                        submitter.disabled = false;
                        submitter.removeAttribute('aria-busy');
                        submitter.innerHTML = submitter.dataset.originalHtml;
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
    let dirtyForms = new WeakSet();
    document.querySelectorAll('form[data-guard-unsaved]').forEach((form) => {
        const initial = new FormData(form);
        const snapshot = JSON.stringify([...initial.entries()].filter(([k]) => !k.startsWith('_token')));
        form.addEventListener('input', () => {
            const now = JSON.stringify([...new FormData(form).entries()].filter(([k]) => !k.startsWith('_token')));
            if (now !== snapshot) dirtyForms.add(form);
            else dirtyForms.delete(form);
        });
        form.addEventListener('submit', () => {
            form.dataset.submitting = '1';
        });
    });
    window.addEventListener('beforeunload', (e) => {
        let dirty = false;
        document.querySelectorAll('form[data-guard-unsaved]').forEach((form) => {
            if (form.dataset.submitting === '1' || form.dataset.confirmed === '1') return;
            const initial = new FormData(form);
            const now = JSON.stringify([...initial.entries()].filter(([k]) => !k.startsWith('_token')));
            const snapshot = JSON.stringify([...new FormData(form).entries()].filter(([k]) => !k.startsWith('_token')));
            if (dirtyForms.has(form) || now !== snapshot) dirty = true;
        });
        if (dirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
}

function initLegacyModals() {
    // Minimal modal open/close for legacy data-toggle="modal" triggers (category create modal).
    document.addEventListener('click', (e) => {
        const open = e.target.closest('[data-toggle="modal"][data-target]');
        if (open) {
            const target = document.querySelector(open.dataset.target);
            if (target) {
                target.classList.add('is-open');
                target.removeAttribute('aria-hidden');
                target.querySelector('input:not([type="hidden"]), select, textarea, button')?.focus();
            }
        }
        const close = e.target.closest('[data-dismiss="modal"]');
        if (close) {
            const modal = close.closest('.modal');
            modal?.classList.remove('is-open');
            modal?.setAttribute('aria-hidden', 'true');
        }
        if (e.target.classList?.contains('modal')) {
            e.target.classList.remove('is-open');
            e.target.setAttribute('aria-hidden', 'true');
        }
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

ready(() => {
    initSidebar();
    initToasts();
    initConfirmModal();
    initForms();
    initUnsavedGuard();
    initLegacyModals();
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
