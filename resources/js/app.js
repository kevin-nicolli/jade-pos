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

ready(() => {
    initSidebar();
    initToasts();
    initConfirmModal();
    initForms();
    initUnsavedGuard();
    initLegacyModals();
    document.documentElement.classList.add('admin-ready');
});
