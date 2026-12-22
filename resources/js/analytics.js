import Chart from 'chart.js/auto';

const ALLOWED_TYPES = new Set(['bar', 'line', 'doughnut']);
const ALLOWED_FORMATS = new Set(['currency', 'number', 'percent']);
const PALETTE = ['#059669', '#0ea5e9', '#8b5cf6', '#f59e0b', '#ef4444', '#14b8a6'];
const chartInstances = new WeakMap();

function isFiniteNumber(value) {
    return (typeof value === 'number' && Number.isFinite(value))
        || (typeof value === 'string' && value.trim() !== '' && Number.isFinite(Number(value)));
}

/**
 * Client-side mirror of ChartSpecValidator. Only whitelisted spec fields survive.
 * AI-provided images, URLs, HTML or unknown keys are never used for rendering.
 */
export function sanitizeChartSpec(raw) {
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) {
        throw new Error('Invalid chart specification.');
    }

    if (!ALLOWED_TYPES.has(raw.type)) {
        throw new Error('Unsupported chart type.');
    }

    if (!ALLOWED_FORMATS.has(raw.value_format)) {
        throw new Error('Unsupported chart value format.');
    }

    if (!Array.isArray(raw.labels) || raw.labels.length < 1 || raw.labels.length > 40) {
        throw new Error('Chart labels must contain 1 to 40 items.');
    }

    const labels = raw.labels.map((label) => String(label ?? '').trim());
    if (labels.some((label) => label === '' || label.length > 80)) {
        throw new Error('Chart labels must be non-empty and at most 80 characters.');
    }

    if (!Array.isArray(raw.datasets) || raw.datasets.length < 1 || raw.datasets.length > 6) {
        throw new Error('Chart datasets must contain 1 to 6 items.');
    }

    const datasets = raw.datasets.map((dataset) => {
        if (!dataset || typeof dataset !== 'object' || Array.isArray(dataset)) {
            throw new Error('Invalid chart dataset.');
        }

        if (!Array.isArray(dataset.data) || dataset.data.length !== labels.length) {
            throw new Error('Each dataset must have one value per label.');
        }

        if (!dataset.data.every(isFiniteNumber)) {
            throw new Error('Chart data must contain finite numbers only.');
        }

        return {
            label: String(dataset.label ?? 'Value').trim().slice(0, 80) || 'Value',
            data: dataset.data.map((value) => Number(value)),
        };
    });

    return {
        type: raw.type,
        labels,
        datasets,
        value_format: raw.value_format,
    };
}

function formatValue(value, format, currencySymbol = '₱') {
    const number = Number(value);
    if (!Number.isFinite(number)) {
        return '—';
    }

    if (format === 'percent') {
        return `${number.toLocaleString(undefined, { maximumFractionDigits: 1 })}%`;
    }

    if (format === 'currency') {
        return `${currencySymbol}${number.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    return number.toLocaleString(undefined, { maximumFractionDigits: 2 });
}

function renderDataTable(root, spec, title) {
    const holder = root.querySelector('[data-analytics-table]');
    if (!holder) {
        return;
    }

    holder.replaceChildren();
    const table = document.createElement('table');
    table.className = 'w-full min-w-[320px] border-collapse text-left text-xs text-stone-600';

    const caption = document.createElement('caption');
    caption.className = 'sr-only';
    caption.textContent = `Data table for ${title || 'chart'}`;
    table.appendChild(caption);

    const thead = document.createElement('thead');
    const headRow = document.createElement('tr');
    const labelHeader = document.createElement('th');
    labelHeader.scope = 'col';
    labelHeader.className = 'border-b border-stone-200 px-2 py-1.5 font-semibold text-stone-700';
    labelHeader.textContent = 'Label';
    headRow.appendChild(labelHeader);

    spec.datasets.forEach((dataset) => {
        const th = document.createElement('th');
        th.scope = 'col';
        th.className = 'border-b border-stone-200 px-2 py-1.5 text-right font-semibold text-stone-700';
        th.textContent = dataset.label;
        headRow.appendChild(th);
    });
    thead.appendChild(headRow);
    table.appendChild(thead);

    const tbody = document.createElement('tbody');
    spec.labels.forEach((label, index) => {
        const row = document.createElement('tr');
        const th = document.createElement('th');
        th.scope = 'row';
        th.className = 'border-b border-stone-100 px-2 py-1.5 font-medium text-stone-800';
        th.textContent = label;
        row.appendChild(th);

        spec.datasets.forEach((dataset) => {
            const td = document.createElement('td');
            td.className = 'border-b border-stone-100 px-2 py-1.5 text-right tabular-nums';
            td.textContent = formatValue(dataset.data[index], spec.value_format);
            row.appendChild(td);
        });

        tbody.appendChild(row);
    });
    table.appendChild(tbody);

    holder.appendChild(table);
}

/**
 * Validated Chart.js wrapper. The only entry point for rendering analytics charts.
 */
export function renderChart(root, rawSpec, title = '') {
    if (!root) {
        throw new Error('Chart container is missing.');
    }

    const spec = sanitizeChartSpec(rawSpec);
    const canvas = root.querySelector('[data-analytics-canvas]');
    if (!(canvas instanceof HTMLCanvasElement)) {
        throw new Error('Chart canvas is missing.');
    }

    const existing = chartInstances.get(root);
    if (existing) {
        existing.destroy();
        chartInstances.delete(root);
    }

    const isDoughnut = spec.type === 'doughnut';
    const datasets = spec.datasets.map((dataset, index) => {
        const color = PALETTE[index % PALETTE.length];
        return {
            label: dataset.label,
            data: dataset.data,
            borderColor: isDoughnut ? '#ffffff' : color,
            backgroundColor: isDoughnut
                ? dataset.data.map((_, itemIndex) => `${PALETTE[itemIndex % PALETTE.length]}cc`)
                : `${color}${spec.type === 'line' ? '22' : 'cc'}`,
            borderWidth: 2,
            borderRadius: spec.type === 'bar' ? 6 : 0,
            maxBarThickness: 48,
            tension: spec.type === 'line' ? 0.3 : 0,
            fill: false,
            pointRadius: spec.type === 'line' ? 2 : 0,
            pointHoverRadius: spec.type === 'line' ? 4 : 0,
        };
    });

    const options = {
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 250 },
        interaction: isDoughnut
            ? { mode: 'nearest', intersect: true }
            : { mode: 'index', intersect: false },
        plugins: {
            legend: {
                display: isDoughnut || spec.datasets.length > 1,
                position: 'bottom',
                labels: {
                    usePointStyle: true,
                    boxWidth: 10,
                    padding: 14,
                    font: { size: 12 },
                },
            },
            tooltip: {
                callbacks: {
                    label(context) {
                        const rawValue = isDoughnut
                            ? context.raw
                            : (context.parsed?.y ?? context.parsed?.x ?? context.raw);
                        const formatted = formatValue(rawValue, spec.value_format);

                        if (isDoughnut) {
                            const total = (context.dataset.data || []).reduce((sum, item) => sum + Number(item || 0), 0);
                            const share = total !== 0 ? ((Number(rawValue) / total) * 100).toFixed(1) : '0.0';
                            return `${context.label}: ${formatted} (${share}%)`;
                        }

                        return `${context.dataset.label}: ${formatted}`;
                    },
                },
            },
        },
        scales: isDoughnut
            ? {}
            : {
                x: {
                    grid: { display: false },
                    ticks: { autoSkip: true, maxRotation: 45, font: { size: 11 } },
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        font: { size: 11 },
                        callback: (value) => formatValue(value, spec.value_format),
                    },
                },
            },
    };

    const chart = new Chart(canvas.getContext('2d'), {
        type: spec.type,
        data: {
            labels: spec.labels,
            datasets,
        },
        options,
    });

    chartInstances.set(root, chart);
    renderDataTable(root, spec, title || root.dataset.chartTitle || '');
    canvas.setAttribute('aria-label', title || 'Analytics chart');

    return spec;
}

function slugify(value) {
    return String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);
}

function csvCell(value) {
    let text = String(value ?? '');
    if (/^[=+\-@]/.test(text)) {
        text = `'${text}`;
    }
    return `"${text.replace(/"/g, '""')}"`;
}

function initStaticCharts() {
    document.querySelectorAll('[data-analytics-chart-root]').forEach((root) => {
        if (root.closest('[data-ask-result]')) {
            return;
        }
        const specElement = root.querySelector('script[data-chart-spec]');
        if (!specElement) {
            return;
        }

        try {
            const spec = JSON.parse(specElement.textContent || '{}');
            const card = root.closest('.bg-white');
            const title = card?.querySelector('h2')?.textContent?.trim() || '';
            renderChart(root, spec, title);
        } catch (error) {
            console.error('Unable to render pinned analytics chart.', error);
            const holder = root.querySelector('[data-analytics-table]');
            if (holder) {
                holder.textContent = 'This pinned chart could not be rendered.';
            }
        }
    });
}

function parseJsonScript(root, selector) {
    const element = root.querySelector(selector);
    if (!element) {
        return null;
    }

    try {
        return JSON.parse(element.textContent || 'null');
    } catch {
        return null;
    }
}

function initAskRoot(root) {
    const form = root.querySelector('[data-ask-form]');
    const input = root.querySelector('[data-ask-input]');
    const rangeSelect = root.querySelector('[data-ask-range]');
    const submitButton = root.querySelector('[data-ask-submit]');
    const submitLabel = root.querySelector('[data-ask-submit-label]');
    const statusEl = root.querySelector('[data-ask-status]');
    const resultEl = root.querySelector('[data-ask-result]');
    const titleEl = root.querySelector('[data-ask-title]');
    const rangeLabelEl = root.querySelector('[data-ask-range-label]');
    const sourceEl = root.querySelector('[data-ask-source]');
    const cachedEl = root.querySelector('[data-ask-cached]');
    const noticeEl = root.querySelector('[data-ask-notice]');
    const summaryEl = root.querySelector('[data-ask-summary]');
    const recListEl = root.querySelector('[data-ask-recommendations]');
    const chartRoot = root.querySelector('[data-ask-chart-wrap] [data-analytics-chart-root]');
    const exportButton = root.querySelector('[data-ask-export]');
    const pinButton = root.querySelector('[data-ask-pin]');
    const pinLabel = root.querySelector('[data-ask-pin-label]');
    const actionStatusEl = root.querySelector('[data-ask-action-status]');

    if (!form || !input || !submitButton || !resultEl || !chartRoot) {
        return;
    }

    const fallbackPayload = parseJsonScript(root, '[data-ask-fallback]');
    let current = null;
    let busy = false;

    const setStatus = (message) => {
        if (statusEl) {
            statusEl.textContent = message || '';
        }
    };

    const setActionStatus = (message) => {
        if (actionStatusEl) {
            actionStatusEl.textContent = message || '';
        }
    };

    const clearActionState = () => {
        if (exportButton) {
            exportButton.disabled = false;
        }
        if (pinButton) {
            pinButton.disabled = false;
        }
        if (pinLabel) {
            pinLabel.textContent = 'Pin to Dashboard';
        }
        setActionStatus('');
    };

    const renderResult = (payload, question, notice = '') => {
        if (!payload || typeof payload !== 'object') {
            throw new Error('Empty analytics response.');
        }

        const chartSpec = sanitizeChartSpec(payload.chart_spec);
        const title = String(payload.title || 'Store analytics');
        const summary = String(payload.summary || '');
        const recommendations = Array.isArray(payload.recommendations)
            ? payload.recommendations.map((item) => String(item)).filter((item) => item.trim() !== '')
            : [];

        resultEl.classList.remove('hidden');
        titleEl.textContent = title;
        if (rangeLabelEl) {
            const rangeLabel = payload.range?.label ? String(payload.range.label) : '';
            rangeLabelEl.textContent = rangeLabel;
        }
        if (sourceEl) {
            sourceEl.textContent = payload.source === 'ai' ? 'AI insights' : 'Rule-based';
        }
        if (cachedEl) {
            cachedEl.classList.toggle('hidden', !payload.cached);
        }
        if (noticeEl) {
            noticeEl.textContent = notice;
            noticeEl.classList.toggle('hidden', !notice);
        }
        if (summaryEl) {
            summaryEl.textContent = summary;
        }

        if (recListEl) {
            recListEl.replaceChildren();
            recommendations.forEach((recommendation) => {
                const li = document.createElement('li');
                li.className = 'flex gap-2';
                const marker = document.createElement('span');
                marker.className = 'mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500';
                marker.setAttribute('aria-hidden', 'true');
                const text = document.createElement('span');
                text.textContent = recommendation;
                li.appendChild(marker);
                li.appendChild(text);
                recListEl.appendChild(li);
            });
        }

        renderChart(chartRoot, chartSpec, title);
        current = {
            title,
            chart_spec: chartSpec,
            question,
            payload,
        };
        clearActionState();
    };

    const renderFallback = (question, notice) => {
        if (!fallbackPayload) {
            throw new Error('Fallback analytics data is unavailable.');
        }

        renderResult(
            {
                ...fallbackPayload,
                source: 'rule_based',
                cached: false,
                title: `${fallbackPayload.title || 'Store snapshot'} (rule-based)`,
            },
            question,
            notice
        );
    };

    const runQuestion = async (rawQuestion) => {
        const question = String(rawQuestion || '').trim();
        if (busy) {
            return;
        }
        if (question.length < 2) {
            setStatus('Type a question about your sales, profit, products, or peak hours.');
            input.focus();
            return;
        }

        busy = true;
        submitButton.disabled = true;
        if (submitLabel) {
            submitLabel.textContent = 'Asking…';
        }
        setStatus('Building your chart from aggregated store metrics…');

        if (navigator.onLine === false) {
            try {
                renderFallback(question, 'You are offline. Showing a local rule-based snapshot from the last server calculation.');
                setStatus('');
            } catch (error) {
                setStatus(error instanceof Error ? error.message : 'Unable to build the fallback chart.');
            } finally {
                busy = false;
                submitButton.disabled = false;
                if (submitLabel) {
                    submitLabel.textContent = 'Ask';
                }
            }
            return;
        }

        const dateRange = rangeSelect?.value || '30d';
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        try {
            const response = await fetch(root.dataset.askUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    question,
                    date_range: dateRange,
                    report_type: root.dataset.reportType || 'dashboard',
                    channel: root.dataset.channel || 'all',
                }),
            });

            let data = null;
            try {
                data = await response.json();
            } catch {
                data = null;
            }

            if (!response.ok) {
                if (response.status === 422 && data?.errors) {
                    const firstError = Object.values(data.errors).flat()[0];
                    throw new Error(String(firstError || 'Please check your question and date range.'));
                }
                throw new Error(String(data?.message || `Request failed (${response.status}).`));
            }

            if (!data || !data.chart_spec) {
                throw new Error('The response did not contain a valid chart.');
            }

            let notice = '';
            if (data.source === 'rule_based') {
                if (data.fallback_reason === 'disabled') {
                    notice = 'AI insights are turned off. Showing the rule-based analysis instead.';
                } else if (data.fallback_reason === 'provider_error') {
                    notice = 'The AI provider is unavailable right now. Showing the rule-based analysis instead.';
                } else if (data.fallback_reason === 'invalid_output') {
                    notice = 'The AI response failed chart validation. Showing the rule-based analysis instead.';
                }
            }

            renderResult(data, question, notice);
            setStatus('');
        } catch (error) {
            const isNetworkError = error instanceof TypeError || navigator.onLine === false;
            if (isNetworkError) {
                try {
                    renderFallback(question, 'The network is unavailable. Showing a local rule-based snapshot.');
                    setStatus('');
                } catch {
                    setStatus('Could not reach the analytics service. Please try again.');
                }
            } else {
                setStatus(error instanceof Error ? error.message : 'Could not build the chart. Please try again.');
            }
        } finally {
            busy = false;
            submitButton.disabled = false;
            if (submitLabel) {
                submitLabel.textContent = 'Ask';
            }
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        runQuestion(input.value);
    });

    root.querySelectorAll('[data-ask-chip]').forEach((chip) => {
        chip.addEventListener('click', () => {
            input.value = chip.textContent?.trim() || '';
            const chipRange = chip.dataset.range;
            if (chipRange && rangeSelect && [...rangeSelect.options].some((option) => option.value === chipRange)) {
                rangeSelect.value = chipRange;
            }
            runQuestion(input.value);
        });
    });

    if (exportButton) {
        exportButton.addEventListener('click', () => {
            if (!current) {
                return;
            }
            const spec = current.chart_spec;
            const rows = [];
            rows.push([csvCell('Label'), ...spec.datasets.map((dataset) => csvCell(dataset.label))].join(','));
            spec.labels.forEach((label, index) => {
                rows.push([csvCell(label), ...spec.datasets.map((dataset) => csvCell(dataset.data[index]))].join(','));
            });
            const csv = `\uFEFF${rows.join('\r\n')}`;
            const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `${slugify(current.title) || 'ask-your-data'}.csv`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            setActionStatus('CSV exported.');
        });
    }

    if (pinButton) {
        pinButton.addEventListener('click', async () => {
            if (!current) {
                return;
            }
            pinButton.disabled = true;
            setActionStatus('Pinning chart…');
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            try {
                const response = await fetch(root.dataset.pinUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        title: current.title,
                        chart_spec: current.chart_spec,
                    }),
                });
                const data = await response.json().catch(() => null);
                if (!response.ok) {
                    throw new Error(String(data?.message || 'Could not pin this chart.'));
                }
                if (pinLabel) {
                    pinLabel.textContent = 'Pinned';
                }
                setActionStatus('Pinned to Dashboard. Open the Dashboard to see it.');
            } catch (error) {
                pinButton.disabled = false;
                setActionStatus(error instanceof Error ? error.message : 'Could not pin this chart.');
            }
        });
    }
}

function initAnalytics() {
    initStaticCharts();
    document.querySelectorAll('[data-ask-root]').forEach(initAskRoot);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAnalytics);
} else {
    initAnalytics();
}

window.JadeAnalytics = {
    sanitizeChartSpec,
    renderChart,
};
