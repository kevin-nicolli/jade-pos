<div id="inbox-app" class="inbox-page" data-inbox-app
     data-inbox-expense-url="{{ route('expenses.create', [], false) }}"
     data-inbox-purchase-url="{{ route('purchases.create', [], false) }}"
     data-inbox-utang-url="{{ route('utang.index', [], false) }}">
    <header class="inbox-header">
        <div class="inbox-header-inner">
            <div class="inbox-brand">
                <span class="inbox-brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13.5 6.2 5h11.6L20 13.5M4 13.5h4.2l1.2 2.25h5.2l1.2-2.25H20M5.5 13.5V19h13v-5.5"/></svg>
                </span>
                <div>
                    <div class="inbox-title">Shared Inbox</div>
                    <div class="inbox-subtitle">Receipts, GCash/Maya screenshots and PDFs</div>
                </div>
            </div>
            <a href="{{ route('app.pos.index') }}" class="inbox-btn inbox-btn-light">Back to POS</a>
        </div>
    </header>

    <main class="inbox-main">
        <div id="inbox-alert" class="inbox-alert inbox-hidden" role="status" aria-live="polite" data-inbox-alert></div>

        <section class="inbox-upload-card" aria-label="Add receipt or screenshot">
            <div>
                <h1>Review shared receipts</h1>
                <p>Drafts stay on this device. Nothing is posted to sales, purchases, expenses or stock until you act on it.</p>
            </div>
            <button type="button" class="inbox-btn inbox-btn-primary" data-inbox-upload>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M4 16.5V19a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-2.5"/></svg>
                Upload Receipt / Screenshot
            </button>
            <input id="inbox-file-input" class="inbox-sr-only" type="file" accept="image/*,application/pdf" multiple data-inbox-file-input>
            <p class="inbox-upload-hint">Accepts JPG, PNG, WebP and PDF. Files stay on this device.</p>
        </section>

        <section class="inbox-toolbar" aria-label="Inbox filters">
            <div class="inbox-tabs" role="tablist" aria-label="Filter inbox items">
                <button type="button" class="inbox-tab is-active" role="tab" aria-selected="true" data-inbox-filter="pending">
                    Pending <span class="inbox-tab-count" data-inbox-count="pending">0</span>
                </button>
                <button type="button" class="inbox-tab" role="tab" aria-selected="false" data-inbox-filter="done">
                    Done <span class="inbox-tab-count" data-inbox-count="done">0</span>
                </button>
                <button type="button" class="inbox-tab" role="tab" aria-selected="false" data-inbox-filter="all">
                    All <span class="inbox-tab-count" data-inbox-count="all">0</span>
                </button>
            </div>
        </section>

        <section id="inbox-list" class="inbox-list" aria-live="polite" data-inbox-list></section>

        <section id="inbox-empty" class="inbox-empty inbox-hidden" data-inbox-empty>
            <span class="inbox-empty-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13.5 6.2 5h11.6L20 13.5M4 13.5h4.2l1.2 2.25h5.2l1.2-2.25H20M5.5 13.5V19h13v-5.5"/></svg>
            </span>
            <h2 data-inbox-empty-title>Inbox is empty</h2>
            <p data-inbox-empty-text>Shared receipts and screenshots wait here until you review them. Nothing is posted automatically.</p>
            <div class="inbox-howto">
                <div>
                    <strong>Android (installed app)</strong>
                    <p>Open GCash, Maya or Gallery. Tap Share, then choose Jade POS. The image, screenshot or PDF opens here for review.</p>
                </div>
                <div>
                    <strong>iPhone, iPad or Desktop</strong>
                    <p>Tap <strong>Upload Receipt / Screenshot</strong> above and choose an image or PDF from Files or Photos.</p>
                </div>
            </div>
        </section>
    </main>

    <div id="inbox-lightbox" class="inbox-lightbox inbox-hidden" role="dialog" aria-modal="true" aria-labelledby="inbox-lightbox-title" aria-hidden="true" data-inbox-lightbox>
        <div class="inbox-lightbox-panel">
            <div class="inbox-lightbox-head">
                <h2 id="inbox-lightbox-title" data-inbox-lightbox-title>File</h2>
                <button type="button" class="inbox-btn inbox-btn-secondary" data-inbox-lightbox-close>Close</button>
            </div>
            <div class="inbox-lightbox-body" data-inbox-lightbox-body></div>
        </div>
    </div>

    <div id="inbox-toast" class="inbox-toast inbox-hidden" role="status" aria-live="polite" data-inbox-toast>
        <span data-inbox-toast-text></span>
        <button type="button" class="inbox-toast-action inbox-hidden" data-inbox-toast-action></button>
    </div>
</div>
