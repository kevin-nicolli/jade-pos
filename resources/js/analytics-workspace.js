import Chart from 'chart.js/auto';

const COLORS = {
    emerald: '#059669',
    emeraldSoft: 'rgba(5, 150, 105, 0.78)',
    emeraldLine: '#047857',
    mint: '#6ee7b7',
    sky: '#0284c7',
    skySoft: 'rgba(2, 132, 199, 0.82)',
    amber: '#d97706',
    amberSoft: 'rgba(217, 119, 6, 0.72)',
    rose: '#e11d48',
    violet: '#7c3aed',
    ink: '#1c1917',
    stone: '#a8a29e',
    grid: 'rgba(120, 113, 108, 0.12)',
    tick: '#78716c',
};

const PALETTE = ['#059669', '#0284c7', '#7c3aed', '#d97706', '#e11d48', '#0f766e', '#475569'];

const METHOD_COLORS = {
    Cash: '#059669',
    GCash: '#0284c7',
    Maya: '#7c3aed',
    GrabPay: '#d97706',
    'Store Credit / Utang': '#e11d48',
    Other: '#78716c',
};

const reducedMotion = typeof window !== 'undefined'
    && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

let pluginsRegistered = false;

function registerChartPlugins() {
    if (pluginsRegistered) return;
    pluginsRegistered = true;
    Chart.defaults.font.family = 'inherit';

    Chart.register({
        id: 'workspaceCenterText',
        afterDraw(chart, args, pluginOptions) {
            if (!pluginOptions || !pluginOptions.text) return;
            const { ctx, chartArea } = chart;
            if (!chartArea) return;
            const x = (chartArea.left + chartArea.right) / 2;
            const y = (chartArea.top + chartArea.bottom) / 2;

            ctx.save();
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillStyle = pluginOptions.color || COLORS.ink;
            ctx.font = '700 15px ui-sans-serif, system-ui, -apple-system, sans-serif';
            ctx.fillText(pluginOptions.text, x, y - (pluginOptions.subtext ? 6 : 0));
            if (pluginOptions.subtext) {
                ctx.fillStyle = pluginOptions.subColor || COLORS.tick;
                ctx.font = '600 10px ui-sans-serif, system-ui, -apple-system, sans-serif';
                ctx.fillText(pluginOptions.subtext, x, y + 12);
            }
            ctx.restore();
        },
    });
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function num(value) {
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : 0;
}

function formatNumber(value, maxDigits = 2) {
    const parsed = Number(value);
    if (!Number.isFinite(parsed)) return '—';
    return parsed.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: maxDigits });
}

function formatMoney(value, currency = {}) {
    const parsed = Number(value);
    if (!Number.isFinite(parsed)) return '—';
    const symbol = currency.symbol || '₱';
    const amount = Math.abs(parsed).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const sign = parsed < 0 ? '-' : '';
    return currency.position === 'suffix' ? `${sign}${amount}${symbol}` : `${sign}${symbol}${amount}`;
}

function formatCompact(value, currency = {}, isMoney = true) {
    const parsed = Number(value);
    if (!Number.isFinite(parsed)) return '—';
    const symbol = currency.symbol || '₱';
    const abs = Math.abs(parsed);
    const sign = parsed < 0 ? '-' : '';
    let amount;
    if (abs >= 1000000) {
        amount = `${(abs / 1000000).toFixed(1).replace(/\.0$/, '')}M`;
    } else if (abs >= 1000) {
        amount = `${(abs / 1000).toFixed(1).replace(/\.0$/, '')}k`;
    } else {
        amount = abs.toLocaleString(undefined, { maximumFractionDigits: isMoney ? 0 : 1 });
    }
    if (!isMoney) return `${sign}${amount}`;
    return currency.position === 'suffix' ? `${sign}${amount}${symbol}` : `${sign}${symbol}${amount}`;
}

function formatTime(iso) {
    if (!iso) return '';
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
}

function setText(root, selector, text) {
    const el = typeof selector === 'string' ? root.querySelector(selector) : selector;
    if (el) el.textContent = text;
}

function stylePresetButtons(root, activePreset) {
    root.querySelectorAll('[data-workspace-preset]').forEach((button) => {
        const active = button.dataset.workspacePreset === activePreset;
        button.setAttribute('aria-pressed', String(active));
        button.classList.toggle('border-emerald-600', active);
        button.classList.toggle('bg-emerald-600', active);
        button.classList.toggle('text-white', active);
        button.classList.toggle('shadow-sm', active);
        button.classList.toggle('border-stone-200', !active);
        button.classList.toggle('bg-white', !active);
        button.classList.toggle('text-stone-600', !active);
        button.classList.toggle('hover:border-emerald-300', !active);
        button.classList.toggle('hover:text-emerald-800', !active);
    });
}

function styleChannelButtons(root, activeChannel) {
    root.querySelectorAll('[data-workspace-channel]').forEach((button) => {
        const active = button.dataset.workspaceChannel === activeChannel;
        button.setAttribute('aria-pressed', String(active));
        button.classList.toggle('bg-stone-900', active);
        button.classList.toggle('text-white', active);
        button.classList.toggle('shadow-sm', active);
        button.classList.toggle('text-stone-600', !active);
        button.classList.toggle('hover:bg-white', !active);
        button.classList.toggle('hover:text-stone-900', !active);
    });
}

function stylePillButtons(buttons, activeValue, dataKey) {
    buttons.forEach((button) => {
        const active = button.dataset[dataKey] === activeValue;
        button.setAttribute('aria-pressed', String(active));
        button.classList.toggle('bg-white', active);
        button.classList.toggle('text-stone-900', active);
        button.classList.toggle('shadow-sm', active);
        button.classList.toggle('text-stone-500', !active);
        button.classList.toggle('hover:text-stone-900', !active);
    });
}

function destroyChart(canvas) {
    if (!canvas) return;
    const existing = Chart.getChart(canvas);
    if (existing) existing.destroy();
}

function createChart(canvas, config) {
    if (!canvas) return null;
    destroyChart(canvas);
    registerChartPlugins();
    return new Chart(canvas, {
        ...config,
        options: {
            ...config.options,
            responsive: true,
            maintainAspectRatio: false,
            animation: reducedMotion ? false : { duration: 280 },
        },
    });
}

function setChartOverlay(root, key, message) {
    const overlay = root.querySelector(`[data-chart-overlay="${key}"]`);
    if (!overlay) return;
    overlay.textContent = message || '';
    overlay.classList.toggle('hidden', !message);
}

function renderTable(container, headers, rows) {
    if (!container) return;
    container.replaceChildren();
    if (!rows.length) {
        const empty = document.createElement('p');
        empty.className = 'px-3 py-4 text-center text-xs text-stone-500';
        empty.textContent = 'No data for this period.';
        container.appendChild(empty);
        return;
    }

    const table = document.createElement('table');
    table.className = 'w-full min-w-[460px] border-collapse text-left text-xs text-stone-600';
    const thead = document.createElement('thead');
    const headRow = document.createElement('tr');
    headers.forEach((header, index) => {
        const th = document.createElement('th');
        th.scope = 'col';
        th.className = `whitespace-nowrap border-b border-stone-200 bg-stone-50 px-2.5 py-2 font-semibold text-stone-700 ${index > 0 ? 'text-right' : ''}`;
        th.textContent = header;
        headRow.appendChild(th);
    });
    thead.appendChild(headRow);
    table.appendChild(thead);

    const tbody = document.createElement('tbody');
    rows.forEach((row) => {
        const tr = document.createElement('tr');
        row.forEach((cell, index) => {
            const td = document.createElement('td');
            td.className = `border-t border-stone-100 px-2.5 py-1.5 ${index > 0 ? 'text-right tabular-nums' : 'font-medium text-stone-800'}`;
            td.textContent = cell;
            tr.appendChild(td);
        });
        tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    container.appendChild(table);
}

function setDeltaBadge(el, entry, { invert = false, dark = false } = {}) {
    if (!el) return;
    const base = dark
        ? 'inline-flex items-center gap-0.5 rounded-full border px-2 py-1 text-[10px] font-bold tabular-nums '
        : 'inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-[10px] font-bold tabular-nums ';

    if (!entry || entry.delta_available === false) {
        el.className = `${base}${dark ? 'border-white/10 bg-white/10 text-stone-300' : 'bg-stone-100 text-stone-600'}`;
        el.textContent = 'No compare';
        el.removeAttribute('aria-label');
        return;
    }

    const delta = entry.delta_percent;
    const direction = entry.direction || 'flat';
    if (delta === null || delta === undefined) {
        const isNew = num(entry.value) > 0;
        const good = invert ? !isNew : isNew;
        el.className = `${base}${dark
            ? `border-white/10 ${good ? 'bg-emerald-400/15 text-emerald-200' : 'bg-white/10 text-stone-300'}`
            : good ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-600'}`;
        el.textContent = isNew ? 'New' : 'No change';
        el.removeAttribute('aria-label');
        return;
    }

    const isGood = direction === 'flat'
        ? null
        : (direction === 'up' ? !invert : invert);
    const tone = isGood === null
        ? (dark ? 'border-white/10 bg-white/10 text-stone-300' : 'bg-stone-100 text-stone-600')
        : isGood
            ? (dark ? 'border-white/10 bg-emerald-400/15 text-emerald-200' : 'bg-emerald-50 text-emerald-700')
            : (dark ? 'border-white/10 bg-rose-400/15 text-rose-200' : 'bg-rose-50 text-rose-700');

    const arrow = direction === 'up' ? '↑' : direction === 'down' ? '↓' : '•';
    el.className = `${base}${tone}`;
    el.textContent = `${arrow} ${Math.abs(delta).toFixed(1)}%`;
    el.setAttribute('aria-label', `${direction === 'flat' ? 'No change' : direction === 'up' ? 'Up' : 'Down'} ${Math.abs(delta).toFixed(1)} percent versus previous period`);
}

function setDeltaText(el, entry) {
    if (!el) return;
    const base = 'text-[10px] font-semibold tabular-nums ';
    if (!entry || entry.delta_available === false) {
        el.className = `${base}text-stone-400`;
        el.textContent = '—';
        return;
    }
    if (entry.delta_percent === null || entry.delta_percent === undefined) {
        const isNew = num(entry.value) > 0;
        el.className = `${base}${isNew ? 'text-emerald-300' : 'text-stone-400'}`;
        el.textContent = isNew ? 'New' : '—';
        return;
    }
    const direction = entry.direction || 'flat';
    const arrow = direction === 'up' ? '↑' : direction === 'down' ? '↓' : '•';
    const tone = direction === 'up' ? 'text-emerald-300' : direction === 'down' ? 'text-rose-300' : 'text-stone-400';
    el.className = `${base}${tone}`;
    el.textContent = `${arrow} ${Math.abs(num(entry.delta_percent)).toFixed(1)}%`;
}

function currencyTicks(currency, isMoney = true) {
    return {
        maxTicksLimit: 5,
        color: COLORS.tick,
        font: { size: 10 },
        callback: (value) => formatCompact(value, currency, isMoney),
    };
}

function baseLegend() {
    return {
        display: true,
        position: 'bottom',
        labels: {
            usePointStyle: true,
            pointStyle: 'circle',
            boxWidth: 8,
            boxHeight: 8,
            padding: 14,
            color: '#57534e',
            font: { size: 11 },
        },
    };
}

function dataUrl(baseUrl, params) {
    const url = new URL(baseUrl, window.location.origin);
    Object.entries(params).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') {
            url.searchParams.set(key, String(value));
        }
    });
    return url;
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

async function fetchJson(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers || {}),
        },
    });
    let data = null;
    try {
        data = await response.json();
    } catch {
        data = null;
    }
    if (!response.ok || !data) {
        const message = data?.message || `Request failed (${response.status}).`;
        const error = new Error(message);
        error.status = response.status;
        throw error;
    }
    return data;
}

/* -------------------------------------------------------------------------- */
/* Insights card                                                              */
/* -------------------------------------------------------------------------- */

function renderInsights(root, data) {
    const summaryEl = root.querySelector('[data-insights-summary]');
    const listEl = root.querySelector('[data-insights-recommendations]');
    const sourceEl = root.querySelector('[data-insights-source]');
    const sourceLabelEl = root.querySelector('[data-insights-source-label]');
    const rangeLabelEl = root.querySelector('[data-insights-range-label]');
    const noticeEl = root.querySelector('[data-insights-notice]');
    const metaEl = root.querySelector('[data-insights-meta]');

    const isAi = data.source === 'ai';
    if (summaryEl) {
        summaryEl.textContent = data.summary || 'No business summary is available for this period.';
    }

    if (listEl) {
        const recommendations = Array.isArray(data.recommendations) ? data.recommendations : [];
        listEl.replaceChildren();
        if (!recommendations.length) {
            const li = document.createElement('li');
            li.className = 'flex gap-2.5 text-stone-300';
            li.textContent = 'No actions suggested for this period.';
            listEl.appendChild(li);
        } else {
            recommendations.forEach((recommendation, index) => {
                const li = document.createElement('li');
                li.className = 'flex gap-2.5';
                const badge = document.createElement('span');
                badge.className = 'mt-0.5 grid h-4 w-4 shrink-0 place-items-center rounded-full bg-emerald-400/15 text-[9px] font-bold text-emerald-300';
                badge.textContent = String(index + 1);
                const text = document.createElement('span');
                text.textContent = String(recommendation);
                li.append(badge, text);
                listEl.appendChild(li);
            });
        }
    }

    if (sourceEl) {
        sourceEl.className = `inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide ${
            isAi
                ? 'border-emerald-300/30 bg-emerald-400/15 text-emerald-200'
                : 'border-white/15 bg-white/10 text-stone-200'
        }`;
        sourceEl.textContent = isAi ? 'AI insights' : 'Rule-based';
    }
    if (sourceLabelEl) {
        sourceLabelEl.textContent = isAi ? 'AI analysis' : 'Rule-based analysis';
    }
    if (rangeLabelEl) {
        rangeLabelEl.textContent = data.range?.label || 'Selected period';
    }

    const notices = {
        disabled: 'AI is turned off. Showing rule-based analysis instead.',
        provider_error: 'The AI provider is unavailable. Showing rule-based analysis instead.',
        invalid_output: 'The AI reply failed validation. Showing rule-based analysis instead.',
    };
    const notice = !isAi ? notices[data.fallback_reason] || '' : '';
    if (noticeEl) {
        noticeEl.textContent = notice;
        noticeEl.classList.toggle('hidden', !notice);
    }

    if (metaEl) {
        const parts = [];
        const updated = formatTime(data.generated_at);
        if (updated) parts.push(`Updated ${updated}`);
        if (data.cached) parts.push('Cached for 30 minutes');
        metaEl.textContent = parts.join(' · ') || 'Aggregated store data';
    }

    root.dataset.hasInsights = '1';
}

function insightsParamsFromRoot(root) {
    return {
        report_type: root.dataset.reportType || 'dashboard',
        preset: root.dataset.preset || '30d',
        channel: root.dataset.channel || 'all',
    };
}

async function loadInsights(root, params = {}, { regenerate = false } = {}) {
    if (!root) return;
    const summaryEl = root.querySelector('[data-insights-summary]');
    const noticeEl = root.querySelector('[data-insights-notice]');
    const button = root.querySelector('[data-insights-regenerate]');
    const buttonLabel = root.querySelector('[data-insights-regenerate-label]');

    const sequence = (Number(root.dataset.requestSequence) || 0) + 1;
    root.dataset.requestSequence = String(sequence);
    root.setAttribute('aria-busy', 'true');
    if (button) button.disabled = true;
    if (regenerate && buttonLabel) buttonLabel.textContent = 'Regenerating…';

    if (!regenerate && root.dataset.hasInsights !== '1' && summaryEl) {
        summaryEl.textContent = 'Building your business brief…';
        if (noticeEl) noticeEl.classList.add('hidden');
    }

    try {
        let data;
        if (regenerate) {
            data = await fetchJson(root.dataset.regenerateUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify(params),
            });
        } else {
            data = await fetchJson(dataUrl(root.dataset.insightsUrl, params));
        }

        if (Number(root.dataset.requestSequence) !== sequence) return;
        renderInsights(root, data);
    } catch (error) {
        if (Number(root.dataset.requestSequence) !== sequence) return;
        const message = error instanceof Error ? error.message : 'Insight request failed.';
        if (root.dataset.hasInsights !== '1') {
            renderInsightsUnavailable(root, message);
        } else if (noticeEl) {
            noticeEl.textContent = message;
            noticeEl.classList.remove('hidden');
        }
    } finally {
        if (Number(root.dataset.requestSequence) === sequence) {
            root.setAttribute('aria-busy', 'false');
            if (button) button.disabled = false;
            if (buttonLabel) buttonLabel.textContent = 'Regenerate';
        }
    }
}

function renderInsightsUnavailable(root, message) {
    const summaryEl = root.querySelector('[data-insights-summary]');
    const listEl = root.querySelector('[data-insights-recommendations]');
    const sourceEl = root.querySelector('[data-insights-source]');
    const sourceLabelEl = root.querySelector('[data-insights-source-label]');
    const noticeEl = root.querySelector('[data-insights-notice]');
    const metaEl = root.querySelector('[data-insights-meta]');

    if (summaryEl) summaryEl.textContent = 'The business brief could not be loaded right now. Try again.';
    if (listEl) {
        listEl.replaceChildren();
        const li = document.createElement('li');
        li.className = 'flex gap-2.5 text-stone-300';
        li.textContent = 'Recommendations are unavailable right now.';
        listEl.appendChild(li);
    }
    if (sourceEl) {
        sourceEl.className = 'inline-flex items-center rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-stone-200';
        sourceEl.textContent = 'Unavailable';
    }
    if (sourceLabelEl) sourceLabelEl.textContent = 'Insights unavailable';
    if (metaEl) metaEl.textContent = 'Could not load';
    if (noticeEl) {
        noticeEl.textContent = message;
        noticeEl.classList.remove('hidden');
    }
}

/* -------------------------------------------------------------------------- */
/* Workspace charts and sections                                              */
/* -------------------------------------------------------------------------- */

function computeHealth(data, state) {
    const kpis = data?.kpis || {};
    const money = (value) => formatMoney(value, state.currency);
    const revenue = num(kpis.revenue?.value);
    const netProfit = num(kpis.net_profit?.value);
    const revenueEntry = kpis.revenue || {};
    const deltaAvailable = revenueEntry.delta_available !== false && revenueEntry.delta_percent !== null && revenueEntry.delta_percent !== undefined;
    const deltaPercent = num(revenueEntry.delta_percent);
    const direction = revenueEntry.direction || 'flat';

    let profit;
    if (revenue <= 0) {
        profit = { status: 'ok', detail: 'No completed sales yet' };
    } else if (netProfit < 0) {
        profit = { status: 'bad', detail: `Net loss of ${money(Math.abs(netProfit))}` };
    } else if (Math.abs(netProfit) < 0.005) {
        profit = { status: 'ok', detail: 'Breaking even' };
    } else {
        profit = { status: 'good', detail: `Net profit ${money(netProfit)}` };
    }

    let trend;
    if (!deltaAvailable) {
        trend = { status: 'ok', detail: 'No prior period to compare' };
    } else if (direction === 'up') {
        trend = { status: 'good', detail: `Sales up ${Math.abs(deltaPercent).toFixed(1)}% vs prior` };
    } else if (direction === 'down' && Math.abs(deltaPercent) > 10) {
        trend = { status: 'bad', detail: `Sales down ${Math.abs(deltaPercent).toFixed(1)}% vs prior` };
    } else if (direction === 'down') {
        trend = { status: 'ok', detail: `Sales down ${Math.abs(deltaPercent).toFixed(1)}% vs prior` };
    } else {
        trend = { status: 'ok', detail: 'Sales are flat vs prior' };
    }

    const lowStock = kpis.low_stock_count?.value !== undefined
        ? num(kpis.low_stock_count.value)
        : (Array.isArray(data?.low_stock_items) ? data.low_stock_items.length : 0);
    const unit = lowStock === 1 ? 'item' : 'items';
    let stock;
    if (lowStock <= 0) {
        stock = { status: 'good', detail: 'All stock levels are healthy' };
    } else if (lowStock <= 2) {
        stock = { status: 'ok', detail: `${lowStock} low stock ${unit}` };
    } else {
        stock = { status: 'bad', detail: `${lowStock} low stock ${unit} to restock` };
    }

    const netCash = num(data?.cash_summary?.net_cash);
    const cash = netCash < 0
        ? { status: 'ok', detail: 'Cash out is higher this period' }
        : { status: 'good', detail: 'Net cash is positive' };

    const factors = [
        { key: 'profit', label: 'Profit', ...profit },
        { key: 'trend', label: 'Sales trend', ...trend },
        { key: 'stock', label: 'Stock', ...stock },
        { key: 'cash', label: 'Cash', ...cash },
    ];
    const statuses = factors.map((factor) => factor.status);
    const mood = statuses.includes('bad') ? 'bad' : (statuses.includes('ok') ? 'ok' : 'good');
    const copy = {
        good: ['Healthy', 'Your store is in good shape', 'Profit, sales and stock checks are healthy. Keep doing what works.'],
        ok: ['Watch', 'Store is okay, but watch the details', 'Most checks are fine. Watch the amber items below.'],
        bad: ['Needs attention', 'Your store needs attention now', 'One or more checks are in bad shape. Fix the red items first.'],
    };

    return {
        mood,
        label: copy[mood][0],
        headline: copy[mood][1],
        summary: copy[mood][2],
        rangeLabel: data?.range?.label || 'Selected period',
        factors,
    };
}

function renderHealth(state, data) {
    const root = document.querySelector('[data-health-root]');
    if (!root) return;
    const health = computeHealth(data, state);
    const previousMood = root.dataset.healthMood;

    root.dataset.healthMood = health.mood;
    setText(root, '[data-health-label]', health.label);
    setText(root, '[data-health-headline]', health.headline);
    setText(root, '[data-health-summary]', health.summary);
    setText(root, '[data-health-range]', health.rangeLabel);

    const factorsEl = root.querySelector('[data-health-factors]');
    if (factorsEl) {
        const tones = { good: 'Healthy', ok: 'Watch', bad: 'Action' };
        factorsEl.innerHTML = health.factors.map((factor) => `
            <div class="health-factor rounded-xl border px-3 py-2" data-health-factor="${escapeHtml(factor.key)}" data-status="${escapeHtml(factor.status)}">
                <div class="flex items-center justify-between gap-1.5">
                    <span class="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wide">
                        <span class="health-factor-dot h-1.5 w-1.5 rounded-full" aria-hidden="true"></span>
                        ${escapeHtml(factor.label)}
                    </span>
                    <span class="text-[9px] font-bold uppercase tracking-wide opacity-70">${escapeHtml(tones[factor.status] || 'Watch')}</span>
                </div>
                <div class="mt-1 text-xs font-semibold leading-snug" data-health-factor-detail>${escapeHtml(factor.detail)}</div>
            </div>`).join('');
    }

    if (previousMood && previousMood !== health.mood) {
        root.classList.remove('is-pulsing');
        void root.offsetWidth;
        root.classList.add('is-pulsing');
    }
}

function applyKpiTones(root, state, data) {
    const kpis = data?.kpis || {};
    const setTone = (key, tone) => {
        const card = root.querySelector(`[data-kpi-card="${key}"]`);
        if (card) card.dataset.tone = tone;
    };
    const grossProfit = num(kpis.gross_profit?.value);
    const netProfit = num(kpis.net_profit?.value);
    setTone('gross_profit', grossProfit > 0.004 ? 'good' : (grossProfit < -0.004 ? 'bad' : 'neutral'));
    setTone('net_profit', netProfit > 0.004 ? 'good' : (netProfit < -0.004 ? 'bad' : 'neutral'));
    setTone('expenses', 'ok');
    const stockFactor = computeHealth(data, state).factors.find((factor) => factor.key === 'stock');
    setTone('low_stock', stockFactor ? stockFactor.status : 'ok');
}

function setKpiValues(root, state, data) {
    const kpis = data.kpis || {};
    const money = (value) => formatMoney(value, state.currency);

    setText(root, '[data-kpi="revenue"]', money(kpis.revenue?.value));
    setText(root, '[data-kpi="gross_profit"]', money(kpis.gross_profit?.value));
    setText(root, '[data-kpi="net_profit"]', money(kpis.net_profit?.value));
    setText(root, '[data-kpi="expenses"]', money(kpis.expenses?.value));
    setText(root, '[data-kpi="transactions"]', formatNumber(kpis.transactions?.value, 0));
    setText(root, '[data-kpi="average_basket"]', money(kpis.average_basket?.value));
    setText(root, '[data-kpi="low_stock_count"]', formatNumber(kpis.low_stock_count?.value, 0));

    setDeltaBadge(root.querySelector('[data-kpi-delta="revenue"]'), kpis.revenue, { dark: true });
    setDeltaBadge(root.querySelector('[data-kpi-delta="gross_profit"]'), kpis.gross_profit);
    setDeltaBadge(root.querySelector('[data-kpi-delta="net_profit"]'), kpis.net_profit);
    setDeltaBadge(root.querySelector('[data-kpi-delta="expenses"]'), kpis.expenses, { invert: true });
    setDeltaText(root.querySelector('[data-kpi-delta-text="transactions"]'), kpis.transactions);
    setDeltaText(root.querySelector('[data-kpi-delta-text="average_basket"]'), kpis.average_basket);

    const totals = data.timeseries?.totals || {};
    setText(root, '[data-summary="revenue"]', money(totals.revenue));
    setText(root, '[data-summary="net_profit"]', money(totals.net_profit));
    setText(root, '[data-summary="expenses"]', money(totals.expenses));
}

function renderSparkline(root, state, timeseries) {
    const canvas = root.querySelector('#workspaceRevenueSparkline');
    if (!canvas) return;
    const datasets = timeseries?.datasets || [];
    const revenue = datasets.find((dataset) => dataset.key === 'revenue')
        || datasets.find((dataset) => String(dataset.label || '').toLowerCase() === 'revenue')
        || { data: [] };
    const values = (revenue.data || []).map(num);

    const hasData = values.length > 0 && values.some((value) => value !== 0);
    canvas.setAttribute('aria-label', hasData ? 'Revenue trend sparkline' : 'No revenue trend data for this period.');
    if (!hasData) {
        destroyChart(canvas);
        return;
    }

    const context = canvas.getContext('2d');
    const gradient = context.createLinearGradient(0, 0, 0, 64);
    gradient.addColorStop(0, 'rgba(110, 231, 183, 0.36)');
    gradient.addColorStop(1, 'rgba(110, 231, 183, 0)');

    createChart(canvas, {
        type: 'line',
        data: {
            labels: timeseries?.labels || [],
            datasets: [{
                data: values,
                borderColor: COLORS.mint,
                backgroundColor: gradient,
                borderWidth: 2,
                fill: true,
                tension: 0.35,
                pointRadius: 0,
                pointHoverRadius: 0,
            }],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    displayColors: false,
                    callbacks: {
                        title: (items) => items[0]?.label || '',
                        label: (context) => formatMoney(context.raw, state.currency),
                    },
                },
            },
            scales: {
                x: { display: false },
                y: { display: false },
            },
        },
    });
}

function renderTrend(root, state) {
    const canvas = root.querySelector('#workspaceTrendChart');
    const timeseries = state.overview?.timeseries || {};
    const labels = timeseries.labels || [];
    const datasets = timeseries.datasets || [];
    const money = (value) => formatMoney(value, state.currency);
    const datasetFor = (key) => datasets.find((dataset) => dataset.key === key) || { data: [] };

    const revenue = (datasetFor('revenue').data || []).map(num);
    const gross = (datasetFor('gross_profit').data || []).map(num);
    const expenses = (datasetFor('expenses').data || []).map(num);
    const net = (datasetFor('net_profit').data || []).map(num);
    const purchases = (datasetFor('purchases').data || []).map(num);
    const view = state.trendView || 'performance';

    const bar = (label, data, color) => ({
        type: 'bar',
        label,
        data,
        backgroundColor: color,
        hoverBackgroundColor: color,
        borderRadius: 6,
        borderSkipped: false,
        maxBarThickness: 28,
        order: 2,
    });
    const line = (label, data, color, dashed = false) => ({
        type: 'line',
        label,
        data,
        borderColor: color,
        backgroundColor: 'transparent',
        borderWidth: 2.5,
        borderDash: dashed ? [5, 4] : [],
        tension: 0.32,
        pointRadius: labels.length > 20 ? 0 : 2,
        pointHoverRadius: 4,
        pointBackgroundColor: color,
        fill: false,
        order: 1,
    });

    const chartDatasets = view === 'spending'
        ? [
            bar('Purchases', purchases, COLORS.skySoft),
            bar('Expenses', expenses, COLORS.amberSoft),
            line('Net profit', net, COLORS.ink),
        ]
        : [
            bar('Revenue', revenue, COLORS.emeraldSoft),
            line('Net profit', net, COLORS.ink),
            line('Expenses', expenses, COLORS.amber, true),
        ];

    const hasActivity = labels.length > 0 && chartDatasets.some((dataset) => dataset.data.some((value) => value !== 0));

    const groupLabel = {
        daily: 'Daily',
        weekly: 'Weekly',
        monthly: 'Monthly',
    }[timeseries.group_by || state.overview?.meta?.group_by] || 'Auto grouped';
    setText(root, '[data-trend-subtitle]', `${groupLabel} view · ${state.overview?.range?.label || 'Selected period'}`);
    setChartOverlay(root, 'trend', !labels.length ? 'No trend data for this period.' : (!hasActivity ? 'No completed activity in this period.' : ''));

    if (canvas) {
        canvas.setAttribute('aria-label', hasActivity
            ? (view === 'spending' ? 'Purchases, expenses and net profit trend chart' : 'Revenue, net profit and expenses trend chart')
            : 'No completed activity in this period for the trend chart.');
        if (!labels.length || !hasActivity) {
            destroyChart(canvas);
        } else {
            createChart(canvas, {
                type: 'bar',
                data: { labels, datasets: chartDatasets },
                options: {
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: baseLegend(),
                        tooltip: {
                            callbacks: {
                                label: (context) => ` ${context.dataset.label}: ${money(context.parsed?.y ?? 0)}`,
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: {
                                autoSkip: true,
                                maxTicksLimit: 7,
                                maxRotation: 0,
                                color: COLORS.tick,
                                font: { size: 10 },
                            },
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: COLORS.grid },
                            ticks: currencyTicks(state.currency),
                        },
                    },
                },
            });
        }
    }

    const tableRows = labels.map((label, index) => [
        String(label),
        money(revenue[index]),
        money(gross[index]),
        money(expenses[index]),
        money(net[index]),
        money(purchases[index]),
    ]);
    renderTable(root.querySelector('[data-chart-table="trend"]'), ['Period', 'Revenue', 'Gross profit', 'Expenses', 'Net profit', 'Purchases'], tableRows);
}

function renderPayments(root, state) {
    const canvas = root.querySelector('#workspacePaymentChart');
    const payments = state.overview?.payments || {};
    const methods = Array.isArray(payments.methods) ? payments.methods : [];
    const active = methods.filter((method) => num(method.revenue) > 0);
    const total = active.reduce((sum, method) => sum + num(method.revenue), 0);
    const money = (value) => formatMoney(value, state.currency);
    const listEl = root.querySelector('[data-payment-list]');
    const creditEl = root.querySelector('[data-payment-credit]');
    const openCredit = num(payments.open_credit);
    const openCreditSales = num(payments.open_credit_sales);

    setChartOverlay(root, 'payment', active.length ? '' : 'No completed payments in this period.');

    if (canvas) {
        canvas.setAttribute('aria-label', active.length ? 'Payment method mix doughnut chart' : 'No completed payments in this period.');
        if (!active.length) {
            destroyChart(canvas);
        } else {
            createChart(canvas, {
                type: 'doughnut',
                data: {
                    labels: active.map((method) => method.method),
                    datasets: [{
                        data: active.map((method) => num(method.revenue)),
                        backgroundColor: active.map((method, index) => METHOD_COLORS[method.method] || PALETTE[index % PALETTE.length]),
                        borderColor: '#ffffff',
                        borderWidth: 3,
                        hoverOffset: 4,
                    }],
                },
                options: {
                    cutout: '68%',
                    layout: { padding: 4 },
                    plugins: {
                        legend: { display: false },
                        workspaceCenterText: {
                            text: formatCompact(total, state.currency),
                            subtext: 'collected',
                        },
                        tooltip: {
                            callbacks: {
                                label: (context) => {
                                    const share = total > 0 ? ((num(context.raw) / total) * 100).toFixed(1) : '0.0';
                                    return ` ${context.label}: ${money(context.raw)} (${share}%)`;
                                },
                            },
                        },
                    },
                },
            });
        }
    }

    if (listEl) {
        if (!active.length) {
            listEl.innerHTML = '<li class="text-xs text-stone-500">No payment data for this period.</li>';
        } else {
            listEl.innerHTML = active.map((method, index) => {
                const color = METHOD_COLORS[method.method] || PALETTE[index % PALETTE.length];
                const percent = num(method.percent);
                return `<li class="flex items-start gap-2.5">
                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" style="background:${color}" aria-hidden="true"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between gap-2 text-xs">
                            <span class="truncate font-semibold text-stone-700">${escapeHtml(method.method)}</span>
                            <span class="shrink-0 font-bold text-stone-900 tabular-nums">${escapeHtml(money(method.revenue))}</span>
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-stone-100"><div class="h-full rounded-full" style="width:${Math.max(2, Math.min(100, percent))}%;background:${color}"></div></div>
                            <span class="w-10 text-right text-[10px] text-stone-500 tabular-nums">${percent.toFixed(1)}%</span>
                        </div>
                    </div>
                </li>`;
            }).join('');
        }
    }

    if (creditEl) {
        if (openCredit > 0) {
            creditEl.textContent = `Open store credit: ${money(openCredit)} across ${formatNumber(openCreditSales, 0)} ${openCreditSales === 1 ? 'sale' : 'sales'}.`;
            creditEl.classList.remove('hidden');
        } else {
            creditEl.classList.add('hidden');
        }
    }

    const tableRows = active.map((method) => [
        String(method.method),
        money(method.revenue),
        formatNumber(method.transactions, 0),
        `${num(method.percent).toFixed(1)}%`,
    ]);
    renderTable(root.querySelector('[data-chart-table="payment"]'), ['Method', 'Revenue', 'Sales', 'Share'], tableRows);
}

function renderPeak(root, state) {
    const canvas = root.querySelector('#workspacePeakChart');
    const peak = state.overview?.peak || {};
    const mode = state.peakMode || 'hours';
    const hourDatasets = peak.datasets || [];
    const revenueDataset = hourDatasets.find((dataset) => String(dataset.label || '').toLowerCase() === 'revenue') || { data: [] };
    const transactionDataset = hourDatasets.find((dataset) => String(dataset.label || '').toLowerCase() === 'transactions') || { data: [] };

    const labels = mode === 'hours' ? (peak.labels || []) : (peak.weekday_labels || []);
    const values = mode === 'hours' ? (revenueDataset.data || []).map(num) : (peak.weekday_revenue || []).map(num);
    const transactions = mode === 'hours' ? (transactionDataset.data || []).map(num) : (peak.weekday_transactions || []).map(num);
    const max = Math.max(...values, 0);
    const hasData = labels.length > 0 && max > 0;
    const money = (value) => formatMoney(value, state.currency);

    setText(root, '[data-peak-hour]', peak.peak_hour || '—');
    setText(root, '[data-peak-day]', peak.peak_day || '—');
    setText(root, '[data-peak-subtitle]', `${mode === 'hours' ? 'Completed sales by hour of day' : 'Completed sales by weekday'} · ${state.overview?.range?.label || 'Selected period'}`);
    setChartOverlay(root, 'peak', hasData ? '' : 'No completed sales in this period.');

    if (canvas) {
        canvas.setAttribute('aria-label', hasData
            ? `Revenue by ${mode === 'hours' ? 'hour of day' : 'weekday'} chart`
            : 'No completed sales in this period.');
        if (!labels.length || !hasData) {
            destroyChart(canvas);
        } else {
            const colors = values.map((value) => (hasData && value === max ? COLORS.amber : COLORS.emeraldSoft));
            createChart(canvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Revenue',
                        data: values,
                        backgroundColor: colors,
                        hoverBackgroundColor: colors,
                        borderRadius: 5,
                        borderSkipped: false,
                        maxBarThickness: mode === 'hours' ? 16 : 36,
                    }],
                },
                options: {
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                title: (items) => String(labels[items[0]?.dataIndex] ?? ''),
                                label: (context) => ` Revenue: ${money(context.parsed?.y ?? 0)}`,
                                afterLabel: (context) => `Transactions: ${formatNumber(transactions[context.dataIndex] ?? 0, 0)}`,
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: {
                                autoSkip: mode === 'hours',
                                maxTicksLimit: mode === 'hours' ? 8 : 7,
                                maxRotation: 0,
                                color: COLORS.tick,
                                font: { size: 10 },
                                callback(value) {
                                    const label = String(this.getLabelForValue(value) ?? '');
                                    return mode === 'hours' ? label.slice(0, 2) : label;
                                },
                            },
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: COLORS.grid },
                            ticks: currencyTicks(state.currency),
                        },
                    },
                },
            });
        }
    }

    const tableRows = hasData ? labels.map((label, index) => [
        String(label),
        money(values[index]),
        formatNumber(transactions[index], 0),
    ]) : [];
    renderTable(root.querySelector('[data-chart-table="peak"]'), [mode === 'hours' ? 'Hour' : 'Weekday', 'Revenue', 'Transactions'], tableRows);
}

function mixRows(data, mode) {
    const breakdown = data?.breakdown || {};
    const key = mode === 'channel' ? 'channel' : (mode === 'categories' ? 'categories' : 'units');
    const source = breakdown[key] || {};
    const rows = Array.isArray(source.rows) ? source.rows : [];
    const mapped = rows.map((row) => {
        const revenue = num(row.revenue);
        const profit = num(row.profit);
        const quantity = num(row.quantity);
        const margin = row.margin_percent !== null && row.margin_percent !== undefined
            ? num(row.margin_percent)
            : (revenue > 0 ? (profit / revenue) * 100 : 0);
        return {
            label: String(row.bucket ?? row.label ?? 'Other'),
            revenue,
            profit,
            quantity,
            margin,
        };
    });
    const limit = mode === 'channel' ? 2 : (mode === 'categories' ? 5 : 6);
    return mapped.sort((a, b) => b.revenue - a.revenue).slice(0, limit);
}

function renderMix(root, state) {
    const canvas = root.querySelector('#workspaceMixChart');
    const mode = state.mixMode || 'channel';
    const rows = mixRows(state.overview, mode);
    const hasData = rows.some((row) => row.revenue !== 0 || row.profit !== 0 || row.quantity !== 0);
    const listEl = root.querySelector('[data-mix-list]');
    const money = (value) => formatMoney(value, state.currency);
    const modeLabels = { channel: 'channel', categories: 'category', units: 'unit' };

    setChartOverlay(root, 'mix', hasData ? '' : 'No sales mix data for this period.');

    if (canvas) {
        canvas.setAttribute('aria-label', hasData ? `Sales mix by ${modeLabels[mode]} chart` : 'No sales mix data for this period.');
        if (!rows.length || !hasData) {
            destroyChart(canvas);
        } else {
            createChart(canvas, {
                type: 'bar',
                data: {
                    labels: rows.map((row) => row.label),
                    datasets: [{
                        label: 'Revenue',
                        data: rows.map((row) => row.revenue),
                        backgroundColor: rows.map((_, index) => PALETTE[index % PALETTE.length]),
                        hoverBackgroundColor: rows.map((_, index) => PALETTE[index % PALETTE.length]),
                        borderRadius: 6,
                        borderSkipped: false,
                        maxBarThickness: 28,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    interaction: { mode: 'nearest', intersect: true },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (context) => ` Revenue: ${money(context.parsed?.x ?? 0)}`,
                                afterLabel: (context) => {
                                    const row = rows[context.dataIndex];
                                    return row ? [`Profit: ${money(row.profit)}`, `Margin: ${row.margin.toFixed(1)}%`] : '';
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            grid: { color: COLORS.grid },
                            ticks: currencyTicks(state.currency),
                        },
                        y: {
                            grid: { display: false },
                            ticks: {
                                color: '#44403c',
                                font: { size: 10, weight: '600' },
                                callback(value) {
                                    const label = String(this.getLabelForValue(value) ?? '');
                                    return label.length > 18 ? `${label.slice(0, 17)}…` : label;
                                },
                            },
                        },
                    },
                },
            });
        }
    }

    if (listEl) {
        if (!hasData) {
            listEl.innerHTML = '<p class="text-xs text-stone-500">No mix data for this period.</p>';
        } else {
            listEl.innerHTML = rows.map((row, index) => `<div class="flex items-center justify-between gap-2.5 text-xs">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="h-2 w-2 shrink-0 rounded-full" style="background:${PALETTE[index % PALETTE.length]}" aria-hidden="true"></span>
                    <span class="truncate font-semibold text-stone-700">${escapeHtml(row.label)}</span>
                </div>
                <div class="flex shrink-0 items-center gap-2 tabular-nums">
                    <span class="font-bold text-stone-900">${escapeHtml(money(row.revenue))}</span>
                    <span class="rounded-full bg-stone-100 px-1.5 py-0.5 text-[10px] font-semibold text-stone-600">${row.margin.toFixed(1)}%</span>
                </div>
            </div>`).join('');
        }
    }

    const tableRows = hasData ? rows.map((row) => [
        row.label,
        money(row.revenue),
        money(row.profit),
        `${row.margin.toFixed(1)}%`,
        formatNumber(row.quantity),
    ]) : [];
    renderTable(root.querySelector('[data-chart-table="mix"]'), ['Mix', 'Revenue', 'Profit', 'Margin', 'Units'], tableRows);
}

function renderProducts(root, state) {
    const canvas = root.querySelector('#workspaceProductsChart');
    const metric = state.productMetric || 'revenue';
    const sourceRows = state.productsPayload?.rows ?? (metric === 'revenue' ? state.overview?.products?.top?.rows ?? [] : []);
    const rows = Array.isArray(sourceRows) ? sourceRows.slice() : [];
    const metricLabel = { revenue: 'Revenue', profit: 'Profit', quantity: 'Units' }[metric] || 'Revenue';
    const money = (value) => formatMoney(value, state.currency);
    const sorted = rows.sort((a, b) => num(b[metric]) - num(a[metric]));
    const chartRows = sorted.slice(0, 7);
    const values = chartRows.map((row) => num(row[metric]));
    const hasData = chartRows.length > 0 && values.some((value) => value !== 0);
    const color = { revenue: COLORS.emerald, profit: COLORS.sky, quantity: COLORS.amber }[metric] || COLORS.emerald;

    setText(root, '[data-products-subtitle]', `${metricLabel} leaders · ${state.overview?.range?.label || 'Selected period'}`);
    setChartOverlay(root, 'products', hasData ? '' : 'No product sales in this period.');

    if (canvas) {
        canvas.setAttribute('aria-label', hasData ? `${metricLabel} top products horizontal bar chart` : 'No product sales in this period.');
        if (!chartRows.length || !hasData) {
            destroyChart(canvas);
        } else {
            createChart(canvas, {
                type: 'bar',
                data: {
                    labels: chartRows.map((row) => String(row.product_name || 'Product')),
                    datasets: [{
                        label: metricLabel,
                        data: values,
                        backgroundColor: color,
                        hoverBackgroundColor: color,
                        borderRadius: 6,
                        borderSkipped: false,
                        maxBarThickness: 24,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    interaction: { mode: 'nearest', intersect: true },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: (context) => ` ${metricLabel}: ${metric === 'quantity' ? formatNumber(context.parsed?.x, 2) : money(context.parsed?.x ?? 0)}`,
                                afterLabel: (context) => {
                                    const row = chartRows[context.dataIndex];
                                    if (!row) return '';
                                    return [
                                        `Revenue: ${money(row.revenue)}`,
                                        `Profit: ${money(row.profit)}`,
                                        `Units: ${formatNumber(row.quantity, 2)}`,
                                    ];
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            beginAtZero: true,
                            grid: { color: COLORS.grid },
                            ticks: metric === 'quantity'
                                ? { maxTicksLimit: 5, color: COLORS.tick, font: { size: 10 }, callback: (value) => formatCompact(value, state.currency, false) }
                                : currencyTicks(state.currency),
                        },
                        y: {
                            grid: { display: false },
                            ticks: {
                                color: '#44403c',
                                font: { size: 10, weight: '600' },
                                callback(value) {
                                    const label = String(this.getLabelForValue(value) ?? '');
                                    return label.length > 22 ? `${label.slice(0, 21)}…` : label;
                                },
                            },
                        },
                    },
                },
            });
        }
    }

    const tableRows = hasData ? sorted.slice(0, 10).map((row) => [
        String(row.product_name || 'Product'),
        money(row.revenue),
        money(row.profit),
        `${formatNumber(row.quantity, 2)} ${row.unit || ''}`.trim(),
    ]) : [];
    renderTable(root.querySelector('[data-chart-table="products"]'), ['Product', 'Revenue', 'Profit', 'Units'], tableRows);
}

function renderStock(root, state) {
    const listEl = root.querySelector('[data-stock-list]');
    const footerEl = root.querySelector('[data-stock-footer]');
    if (!listEl) return;
    const mode = state.stockMode || 'low';
    const money = (value) => formatMoney(value, state.currency);

    if (mode === 'low') {
        const rows = Array.isArray(state.overview?.low_stock_items) ? state.overview.low_stock_items : [];
        if (!rows.length) {
            listEl.innerHTML = '<li class="py-4 text-center text-xs text-stone-500">Stock levels are healthy. No items are at or below alert quantity.</li>';
            if (footerEl) footerEl.textContent = '';
            return;
        }
        listEl.innerHTML = rows.slice(0, 6).map((row) => {
            const quantity = num(row.quantity ?? row.stock_quantity);
            const alert = num(row.alert_quantity);
            const below = quantity < alert;
            const unit = String(row.unit || 'unit');
            return `<li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                <div class="min-w-0">
                    <div class="truncate text-sm font-semibold text-stone-900">${escapeHtml(row.name || row.product_name || 'Product')}</div>
                    <div class="mt-0.5 text-[11px] text-stone-500">Alert at ${escapeHtml(formatNumber(alert, 2))} ${escapeHtml(unit)}</div>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1">
                    <span class="text-sm font-bold text-stone-900 tabular-nums">${escapeHtml(formatNumber(quantity, 2))} ${escapeHtml(unit)}</span>
                    <span class="rounded-full border px-2 py-0.5 text-[10px] font-bold ${below ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-amber-200 bg-amber-50 text-amber-800'}">${below ? 'Below alert' : 'At alert'}</span>
                </div>
            </li>`;
        }).join('');
        if (footerEl) {
            footerEl.textContent = `${rows.length} ${rows.length === 1 ? 'product' : 'products'} at or below alert${rows.length > 6 ? ' · showing 6' : ''}.`;
        }
        return;
    }

    const rows = Array.isArray(state.overview?.products?.slow) ? state.overview.products.slow : [];
    if (!rows.length) {
        listEl.innerHTML = '<li class="py-4 text-center text-xs text-stone-500">No slow-moving products found for this period.</li>';
        if (footerEl) footerEl.textContent = '';
        return;
    }
    listEl.innerHTML = rows.slice(0, 6).map((row) => {
        const days = row.days_since_last_sale;
        const lastSold = row.last_sale_date
            ? (days === null || days === undefined ? 'Last sale recorded' : (days === 0 ? 'Sold today' : `Last sold ${formatNumber(days, 0)} days ago`))
            : 'No completed sale recorded';
        const unit = String(row.unit || 'unit');
        return `<li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
            <div class="min-w-0">
                <div class="truncate text-sm font-semibold text-stone-900">${escapeHtml(row.name || row.product_name || 'Product')}</div>
                <div class="mt-0.5 text-[11px] text-stone-500">${escapeHtml(lastSold)}</div>
            </div>
            <div class="shrink-0 text-right">
                <div class="text-sm font-bold text-stone-900 tabular-nums">${escapeHtml(money(row.stock_value))}</div>
                <div class="mt-0.5 text-[10px] text-stone-500 tabular-nums">${escapeHtml(formatNumber(row.stock_quantity ?? row.quantity, 2))} ${escapeHtml(unit)} on hand</div>
            </div>
        </li>`;
    }).join('');
    if (footerEl) {
        footerEl.textContent = `${rows.length} slow-moving ${rows.length === 1 ? 'product' : 'products'} with stock on hand${rows.length > 6 ? ' · showing 6' : ''}.`;
    }
}

function renderCash(root, state) {
    const cash = state.overview?.cash_summary || {};
    const payments = state.overview?.payments || {};
    const exceptions = state.overview?.exceptions || {};
    const money = (value) => formatMoney(value, state.currency);

    setText(root, '[data-cash="cash_in"]', money(cash.cash_in));
    setText(root, '[data-cash="cash_out"]', money(cash.cash_out));
    const netEl = root.querySelector('[data-cash="net_cash"]');
    if (netEl) {
        netEl.textContent = money(cash.net_cash);
        netEl.classList.remove('text-stone-900', 'text-emerald-700', 'text-rose-700');
        netEl.classList.add(num(cash.net_cash) < 0 ? 'text-rose-700' : (num(cash.net_cash) > 0 ? 'text-emerald-700' : 'text-stone-900'));
    }

    const openCredit = num(payments.open_credit);
    const openCreditSales = num(payments.open_credit_sales);
    setText(root, '[data-cash="open_credit"]', money(openCredit));
    setText(root, '[data-cash="open_credit_note"]', openCreditSales > 0
        ? `${formatNumber(openCreditSales, 0)} ${openCreditSales === 1 ? 'sale' : 'sales'} with an unpaid balance.`
        : 'No unpaid balances in this period.');

    const exceptionRows = [
        ['voids', 'void'],
        ['sale_returns', 'sale return'],
        ['purchase_returns', 'purchase return'],
    ];
    exceptionRows.forEach(([key, noun]) => {
        const entry = exceptions[key] || {};
        const count = num(entry.count);
        setText(root, `[data-exception="${key}"]`, `${formatNumber(count, 0)} ${count === 1 ? noun : `${noun}s`}`);
        setText(root, `[data-exception-amount="${key}"]`, money(entry.amount));
    });

    const adjustments = exceptions.adjustments || {};
    const adjustmentCount = num(adjustments.count);
    setText(root, '[data-exception="adjustments"]', `${formatNumber(adjustmentCount, 0)} ${adjustmentCount === 1 ? 'adjustment' : 'adjustments'}`);
    const netUnits = num(adjustments.net_units);
    setText(root, '[data-exception-amount="adjustments"]', `${netUnits > 0 ? '+' : ''}${formatNumber(netUnits, 2)} net units`);

    const discounts = exceptions.discounts || {};
    const discountedSales = num(discounts.discounted_sale_count);
    setText(root, '[data-exception="discounts"]', `${formatNumber(discountedSales, 0)} discounted ${discountedSales === 1 ? 'sale' : 'sales'}`);
    setText(root, '[data-exception-amount="discounts"]', `${money(discounts.total_amount)} total`);
}

function applyOverview(root, state, data) {
    setText(root, '[data-workspace-range-label]', data.range?.label || 'Selected period');
    renderHealth(state, data);
    applyKpiTones(root, state, data);
    setKpiValues(root, state, data);
    renderSparkline(root, state, data.timeseries);
    renderTrend(root, state);
    renderPayments(root, state);
    renderPeak(root, state);
    renderMix(root, state);
    renderProducts(root, state);
    renderStock(root, state);
    renderCash(root, state);
}

function workspaceParams(state) {
    const params = {
        preset: state.preset,
        channel: state.channel,
        group_by: 'auto',
        metric: 'revenue',
    };
    if (state.preset === 'custom') {
        params.start_date = state.startDate;
        params.end_date = state.endDate;
    }
    return params;
}

function parseDateInput(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || ''));
    if (!match) return null;
    const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
    if (date.getUTCFullYear() !== Number(match[1]) || date.getUTCMonth() !== Number(match[2]) - 1 || date.getUTCDate() !== Number(match[3])) {
        return null;
    }
    return date;
}

function initWorkspace(root) {
    const insightsRoot = root.querySelector('[data-insights-root]');
    const content = root.querySelector('[data-workspace-content]');
    const statusEl = root.querySelector('[data-workspace-status]');
    const errorEl = root.querySelector('[data-workspace-error]');
    const errorMessageEl = root.querySelector('[data-workspace-error-message]');
    const refreshButton = root.querySelector('[data-workspace-refresh]');
    const customPanel = root.querySelector('[data-custom-range]');
    const customStart = root.querySelector('[data-custom-start]');
    const customEnd = root.querySelector('[data-custom-end]');
    const customError = root.querySelector('[data-custom-error]');
    const customToggle = root.querySelector('[data-workspace-preset="custom"]');
    const filterForm = root.querySelector('[data-workspace-filters]');

    const state = {
        preset: root.dataset.initialPreset || 'this_month',
        channel: root.dataset.initialChannel || 'all',
        startDate: null,
        endDate: null,
        currency: {
            symbol: root.dataset.currencySymbol || '₱',
            position: root.dataset.currencyPosition || 'prefix',
        },
        overview: null,
        productsPayload: null,
        trendView: 'performance',
        peakMode: 'hours',
        mixMode: 'channel',
        productMetric: 'revenue',
        stockMode: 'low',
        overviewRequest: 0,
        productRequest: 0,
    };

    function setWorkspaceLoading(loading, message) {
        root.setAttribute('aria-busy', String(loading));
        root.classList.toggle('is-loading', loading);
        content?.classList.toggle('opacity-60', loading);
        if (refreshButton) refreshButton.disabled = loading;
        if (statusEl) statusEl.textContent = message;
    }

    function showWorkspaceError(message) {
        if (!errorEl) return;
        if (errorMessageEl) errorMessageEl.textContent = message;
        errorEl.classList.remove('hidden');
        errorEl.classList.add('flex');
    }

    function hideWorkspaceError() {
        if (!errorEl) return;
        errorEl.classList.add('hidden');
        errorEl.classList.remove('flex');
    }

    function showCustomError(message, invalidInputs = []) {
        if (customError) {
            customError.textContent = message || '';
            customError.classList.toggle('hidden', !message);
        }
        [customStart, customEnd].forEach((input) => {
            if (!input) return;
            const invalid = Boolean(message) && (!invalidInputs.length || invalidInputs.includes(input));
            if (invalid) input.setAttribute('aria-invalid', 'true');
            else input.removeAttribute('aria-invalid');
        });
    }

    function updateChannelUrl(channel) {
        try {
            const url = new URL(window.location.href);
            if (channel === 'all') {
                url.searchParams.delete('channel');
            } else {
                url.searchParams.set('channel', channel);
            }
            window.history.replaceState(null, '', url);
        } catch {
            // URL sync is a convenience only.
        }
    }

    async function loadProductsForMetric() {
        const stateRequest = (state.productRequest += 1);
        setChartOverlay(root, 'products', 'Loading product ranking…');
        const params = workspaceParams(state);
        params.metric = state.productMetric;
        try {
            const data = await fetchJson(dataUrl(root.dataset.productsUrl, params));
            if (state.productRequest !== stateRequest) return;
            state.productsPayload = {
                rows: Array.isArray(data.top?.rows) ? data.top.rows : [],
            };
            renderProducts(root, state);
        } catch {
            if (state.productRequest !== stateRequest) return;
            state.productsPayload = null;
            renderProducts(root, state);
            setChartOverlay(root, 'products', 'Could not load this product ranking. Select the metric again to retry.');
        }
    }

    async function loadOverview({ initial = false } = {}) {
        const requestId = (state.overviewRequest += 1);
        const params = workspaceParams(state);
        state.productRequest += 1;
        state.productsPayload = null;

        setWorkspaceLoading(true, initial ? 'Loading analytics…' : 'Updating analytics…');
        hideWorkspaceError();
        const url = dataUrl(root.dataset.overviewUrl, params);

        try {
            const data = await fetchJson(url);
            if (state.overviewRequest !== requestId) return;
            state.overview = data;
            applyOverview(root, state, data);
            const updated = formatTime(data.meta?.generated_at);
            if (statusEl) statusEl.textContent = updated ? `Updated ${updated}` : 'Analytics updated';
            if (state.productMetric !== 'revenue') {
                await loadProductsForMetric();
            }
        } catch (error) {
            if (state.overviewRequest !== requestId) return;
            const message = error instanceof Error ? error.message : 'Unable to load analytics right now.';
            if (statusEl) statusEl.textContent = 'Could not load analytics.';
            showWorkspaceError(message);
        } finally {
            if (state.overviewRequest === requestId) {
                setWorkspaceLoading(false, statusEl?.textContent || '');
            }
        }
    }

    function loadWorkspaceInsights({ regenerate = false } = {}) {
        if (!insightsRoot) return Promise.resolve();
        const params = workspaceParams(state);
        return loadInsights(insightsRoot, {
            report_type: 'dashboard',
            preset: params.preset,
            channel: params.channel,
            ...(params.preset === 'custom' ? { start_date: params.start_date, end_date: params.end_date } : {}),
        }, { regenerate });
    }

    function refreshAll({ initial = false } = {}) {
        return Promise.allSettled([
            loadOverview({ initial }),
            loadWorkspaceInsights(),
        ]);
    }

    function applyCustomRange() {
        const start = customStart?.value || '';
        const end = customEnd?.value || '';
        const startDate = parseDateInput(start);
        const endDate = parseDateInput(end);
        if (!startDate || !endDate) {
            const invalidInput = !startDate ? customStart : customEnd;
            showCustomError('Choose both a start date and an end date.', [invalidInput]);
            invalidInput?.focus();
            return;
        }
        if (startDate > endDate) {
            showCustomError('The start date must be on or before the end date.', [customStart, customEnd]);
            customEnd?.focus();
            return;
        }
        const days = Math.round((endDate - startDate) / 86400000) + 1;
        if (days > 366) {
            showCustomError('Choose a date range of 366 days or less.', [customStart, customEnd]);
            customEnd?.focus();
            return;
        }
        showCustomError('');
        state.preset = 'custom';
        state.startDate = start;
        state.endDate = end;
        stylePresetButtons(root, 'custom');
        refreshAll();
    }

    root.querySelectorAll('[data-workspace-preset]').forEach((button) => {
        button.addEventListener('click', () => {
            const preset = button.dataset.workspacePreset;
            if (preset === 'custom') {
                const fallbackStart = state.startDate || state.overview?.range?.start_date || '';
                const fallbackEnd = state.endDate || state.overview?.range?.end_date || '';
                if (customPanel) customPanel.classList.remove('hidden');
                if (customStart) customStart.value = fallbackStart;
                if (customEnd) customEnd.value = fallbackEnd;
                state.preset = 'custom';
                state.startDate = fallbackStart;
                state.endDate = fallbackEnd;
                stylePresetButtons(root, 'custom');
                showCustomError('');
                customToggle?.setAttribute('aria-expanded', 'true');
                customStart?.focus();
                return;
            }
            state.preset = preset;
            state.startDate = null;
            state.endDate = null;
            customPanel?.classList.add('hidden');
            customToggle?.setAttribute('aria-expanded', 'false');
            showCustomError('');
            stylePresetButtons(root, preset);
            refreshAll();
        });
    });

    root.querySelectorAll('[data-workspace-channel]').forEach((button) => {
        button.addEventListener('click', () => {
            const channel = button.dataset.workspaceChannel || 'all';
            if (channel === state.channel) return;
            state.channel = channel;
            styleChannelButtons(root, channel);
            updateChannelUrl(channel);
            refreshAll();
        });
    });

    root.querySelector('[data-custom-apply]')?.addEventListener('click', applyCustomRange);
    customStart?.addEventListener('change', () => showCustomError(''));
    customEnd?.addEventListener('change', () => showCustomError(''));
    filterForm?.addEventListener('submit', (event) => {
        event.preventDefault();
        if (state.preset === 'custom' || !customPanel?.classList.contains('hidden')) {
            applyCustomRange();
        } else {
            refreshAll();
        }
    });
    refreshButton?.addEventListener('click', () => refreshAll());
    root.querySelector('[data-workspace-retry]')?.addEventListener('click', () => refreshAll());

    root.querySelectorAll('[data-trend-view]').forEach((button) => {
        button.addEventListener('click', () => {
            state.trendView = button.dataset.trendView || 'performance';
            stylePillButtons([...root.querySelectorAll('[data-trend-view]')], state.trendView, 'trendView');
            if (state.overview) renderTrend(root, state);
        });
    });

    root.querySelectorAll('[data-peak-mode]').forEach((button) => {
        button.addEventListener('click', () => {
            state.peakMode = button.dataset.peakMode || 'hours';
            stylePillButtons([...root.querySelectorAll('[data-peak-mode]')], state.peakMode, 'peakMode');
            if (state.overview) renderPeak(root, state);
        });
    });

    root.querySelectorAll('[data-mix-mode]').forEach((button) => {
        button.addEventListener('click', () => {
            state.mixMode = button.dataset.mixMode || 'channel';
            stylePillButtons([...root.querySelectorAll('[data-mix-mode]')], state.mixMode, 'mixMode');
            if (state.overview) renderMix(root, state);
        });
    });

    root.querySelectorAll('[data-product-metric]').forEach((button) => {
        button.addEventListener('click', () => {
            const metric = button.dataset.productMetric || 'revenue';
            if (metric === state.productMetric) return;
            state.productMetric = metric;
            state.productsPayload = null;
            stylePillButtons([...root.querySelectorAll('[data-product-metric]')], metric, 'productMetric');
            if (!state.overview) return;
            if (metric === 'revenue') {
                renderProducts(root, state);
            } else {
                loadProductsForMetric();
            }
        });
    });

    root.querySelectorAll('[data-stock-mode]').forEach((button) => {
        button.addEventListener('click', () => {
            state.stockMode = button.dataset.stockMode || 'low';
            stylePillButtons([...root.querySelectorAll('[data-stock-mode]')], state.stockMode, 'stockMode');
            if (state.overview) renderStock(root, state);
        });
    });

    if (insightsRoot) {
        insightsRoot.querySelector('[data-insights-regenerate]')?.addEventListener('click', () => {
            loadWorkspaceInsights({ regenerate: true });
        });
    }

    stylePresetButtons(root, state.preset);
    styleChannelButtons(root, state.channel);
    refreshAll({ initial: true });
}

function initStandaloneInsights() {
    document.querySelectorAll('[data-insights-root]').forEach((root) => {
        if (root.closest('[data-analytics-workspace]')) return;
        const params = insightsParamsFromRoot(root);
        root.querySelector('[data-insights-regenerate]')?.addEventListener('click', () => {
            loadInsights(root, params, { regenerate: true });
        });
        loadInsights(root, params);
    });
}

function init() {
    registerChartPlugins();
    document.querySelectorAll('[data-analytics-workspace]').forEach(initWorkspace);
    initStandaloneInsights();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}
