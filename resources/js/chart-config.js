import Chart from 'chart.js/auto';

const palette = {
    emerald: '#059669',
    emeraldSoft: 'rgba(5, 150, 105, 0.18)',
    sky: '#0284c7',
    amber: '#d97706',
    red: '#dc2626',
    violet: '#7c3aed',
    stone: '#78716c',
};

function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function withChannel(url, channel) {
    if (!channel || channel === 'all') return url;
    try {
        const target = new URL(url, window.location.origin);
        target.searchParams.set('channel', channel);
        return target.toString();
    } catch (error) {
        return url;
    }
}

async function fetchJson(url, channel = 'all') {
    const response = await fetch(withChannel(url, channel), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
    if (!response.ok) throw new Error('Chart data request failed');
    return response.json();
}

function chartBaseOptions() {
    return {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { labels: { usePointStyle: true, boxWidth: 8, color: '#57534e', font: { size: 11 } } },
            tooltip: {
                callbacks: {
                    label: (ctx) => ` ${ctx.dataset.label || ctx.label || ''}: ${formatMoney(ctx.parsed?.y ?? ctx.parsed ?? 0)}`,
                },
            },
        },
        scales: {
            x: { grid: { display: false }, ticks: { color: '#78716c', font: { size: 10 } } },
            y: { beginAtZero: true, grid: { color: 'rgba(120, 113, 108, 0.12)' }, ticks: { color: '#78716c', font: { size: 10 }, callback: (v) => formatMoney(v) } },
        },
    };
}

function init() {
    const root = document.querySelector('[data-dashboard-charts]');
    if (!root) return;
    Chart.defaults.font.family = 'inherit';
    const channel = root.dataset.channel || 'all';

    const salesCanvas = document.getElementById('salesPurchasesChart');
    if (salesCanvas && root.dataset.salesPurchasesUrl) {
        fetchJson(root.dataset.salesPurchasesUrl, channel).then((response) => {
            const sales = response.sales || {};
            const purchases = response.purchases || {};
            const expenses = response.expenses || {};
            new Chart(salesCanvas, {
                type: 'bar',
                data: {
                    labels: sales.days || [],
                    datasets: [
                        { label: 'Sales', data: sales.data || [], backgroundColor: palette.emerald, borderRadius: 6, maxBarThickness: 22 },
                        { label: 'Purchases', data: purchases.data || [], backgroundColor: palette.sky, borderRadius: 6, maxBarThickness: 22 },
                        { label: 'Expenses', data: expenses.data || [], backgroundColor: palette.red, borderRadius: 6, maxBarThickness: 22 },
                    ],
                },
                options: chartBaseOptions(),
            });
        }).catch(() => {});
    }

    const overviewCanvas = document.getElementById('currentMonthChart');
    if (overviewCanvas && root.dataset.currentMonthUrl) {
        fetchJson(root.dataset.currentMonthUrl, channel).then((response) => {
            new Chart(overviewCanvas, {
                type: 'doughnut',
                data: {
                    labels: ['Sales', 'Purchases', 'Expenses'],
                    datasets: [{
                        data: [response.sales || 0, response.purchases || 0, response.expenses || 0],
                        backgroundColor: [palette.emerald, palette.sky, palette.red],
                        borderWidth: 0,
                        hoverOffset: 4,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '64%',
                    plugins: {
                        legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, color: '#57534e', font: { size: 11 } } },
                        tooltip: { callbacks: { label: (ctx) => ` ${ctx.label}: ${formatMoney(ctx.parsed)}` } },
                    },
                },
            });
        }).catch(() => {});
    }

    const paymentCanvas = document.getElementById('paymentChart');
    if (paymentCanvas && root.dataset.paymentFlowUrl) {
        fetchJson(root.dataset.paymentFlowUrl, channel).then((response) => {
            const base = chartBaseOptions();
            base.scales = { ...base.scales, y: { ...base.scales.y, beginAtZero: true } };
            new Chart(paymentCanvas, {
                type: 'line',
                data: {
                    labels: response.months || [],
                    datasets: [
                        { label: 'Payment Sent', data: response.payment_sent || [], borderColor: palette.amber, backgroundColor: 'rgba(217, 119, 6, 0.08)', fill: true, tension: 0.3, pointRadius: 2 },
                        { label: 'Payment Received', data: response.payment_received || [], borderColor: palette.emerald, backgroundColor: palette.emeraldSoft, fill: true, tension: 0.3, pointRadius: 2 },
                    ],
                },
                options: base,
            });
        }).catch(() => {});
    }

    const categoriesCanvas = document.getElementById('currentMonthCategoriesChart');
    const dataNode = document.getElementById('dashboard-data');
    if (categoriesCanvas && dataNode) {
        try {
            const data = JSON.parse(dataNode.textContent || '{}');
            const categories = data.categories || {};
            if (Object.keys(categories).length) {
                new Chart(categoriesCanvas, {
                    type: 'polarArea',
                    data: {
                        labels: Object.keys(categories),
                        datasets: [{
                            data: Object.values(categories),
                            backgroundColor: ['#059669', '#0284c7', '#d97706', '#dc2626', '#7c3aed', '#0891b2', '#65a30d', '#be185d'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, color: '#57534e', font: { size: 10 } } },
                            tooltip: { callbacks: { label: (ctx) => ` ${ctx.label}: ${formatMoney(ctx.parsed)}` } },
                        },
                    },
                });
            }
        } catch (error) {
            // Ignore malformed chart data; the table below still shows categories.
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}
