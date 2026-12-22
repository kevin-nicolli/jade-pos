@props(['channel' => 'all'])

@once
    @push('page_scripts')
        @vite('resources/js/analytics-workspace.js')
    @endpush
@endonce

@php
    $channel = in_array($channel, ['all', 'b2c', 'b2b'], true) ? $channel : 'all';
    try {
        $analyticsSettings = settings();
        $currencySymbol = $analyticsSettings->currency->symbol ?: '₱';
        $currencyPosition = $analyticsSettings->default_currency_position ?: 'prefix';
    } catch (\Throwable $exception) {
        $currencySymbol = '₱';
        $currencyPosition = 'prefix';
    }
    $presets = [
        'today' => 'Today',
        '7d' => '7 days',
        '30d' => '30 days',
        'this_month' => 'This month',
        'custom' => 'Custom',
    ];
    $channels = [
        'all' => 'All channels',
        'b2c' => 'B2C',
        'b2b' => 'B2B',
    ];
@endphp

<section
    class="analytics-workspace space-y-4 sm:space-y-5"
    data-analytics-workspace
    data-overview-url="{{ route('analytics.overview') }}"
    data-products-url="{{ route('analytics.products') }}"
    data-initial-preset="this_month"
    data-initial-channel="{{ $channel }}"
    data-currency-symbol="{{ $currencySymbol }}"
    data-currency-position="{{ $currencyPosition }}"
    aria-label="Analytics workspace"
    aria-busy="true"
>
    {{-- Workspace heading --}}
    <div class="analytics-reveal flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0">
            <div class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-700">
                <span class="relative flex h-1.5 w-1.5" aria-hidden="true">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-60 motion-reduce:hidden"></span>
                    <span class="relative inline-flex h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                </span>
                Live store view
            </div>
            <h2 class="mt-2 text-2xl font-black tracking-tight text-stone-900 sm:text-[1.75rem]">Analytics workspace</h2>
            <p class="mt-1 max-w-2xl text-xs leading-relaxed text-stone-500 sm:text-sm">Sales, profit, cash and stock signals in one read-only view. Change the period or channel to refresh every card, chart and brief.</p>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <a href="{{ route('profit-loss-report.index') }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl border border-stone-200 bg-white px-3.5 text-xs font-semibold text-stone-700 shadow-sm transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                <x-ui.icon name="search" class="h-4 w-4" /> Ask Your Data
            </a>
            <button type="button" data-workspace-refresh class="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-xl border border-stone-200 bg-white px-3.5 text-xs font-semibold text-stone-700 shadow-sm transition hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:cursor-wait disabled:opacity-60" aria-label="Refresh analytics">
                <x-ui.icon name="refresh" class="h-4 w-4" />
                <span class="hidden sm:inline">Refresh</span>
            </button>
        </div>
    </div>

    {{-- Filters --}}
    <div class="analytics-reveal rounded-2xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4" style="animation-delay: 40ms">
        <form data-workspace-filters novalidate>
            <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-[0.14em] text-stone-400">Period</div>
                    <div class="mt-1.5 flex flex-wrap gap-1.5" role="group" aria-label="Choose date range">
                        @foreach($presets as $key => $label)
                            <button type="button"
                                    data-workspace-preset="{{ $key }}"
                                    @if($key === 'custom') aria-controls="workspace-custom-range" aria-expanded="false" @endif
                                    aria-pressed="{{ $key === 'this_month' ? 'true' : 'false' }}"
                                    class="min-h-[44px] shrink-0 rounded-full border px-3.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 {{ $key === 'this_month' ? 'border-emerald-600 bg-emerald-600 text-white shadow-sm' : 'border-stone-200 bg-white text-stone-600 hover:border-emerald-300 hover:text-emerald-800' }}">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                </div>
                <div class="min-w-0">
                    <div class="text-[10px] font-bold uppercase tracking-[0.14em] text-stone-400">Channel</div>
                    <div class="mt-1.5 inline-flex w-full rounded-xl border border-stone-200 bg-stone-50 p-1 sm:w-auto" role="group" aria-label="Filter analytics by channel">
                        @foreach($channels as $key => $label)
                            <button type="button"
                                    data-workspace-channel="{{ $key }}"
                                    aria-pressed="{{ $channel === $key ? 'true' : 'false' }}"
                                    class="min-h-[44px] flex-1 whitespace-nowrap rounded-lg px-3 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:flex-none {{ $channel === $key ? 'bg-stone-900 text-white shadow-sm' : 'text-stone-600 hover:bg-white hover:text-stone-900' }}">
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div id="workspace-custom-range" data-custom-range class="mt-3 hidden rounded-xl border border-stone-200 bg-stone-50/70 p-3">
                <div class="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                    <label class="block">
                        <span class="text-[10px] font-bold uppercase tracking-wide text-stone-500">Start date</span>
                        <input type="date" data-custom-start aria-describedby="workspace-custom-error" class="mt-1 min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-800 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
                    </label>
                    <label class="block">
                        <span class="text-[10px] font-bold uppercase tracking-wide text-stone-500">End date</span>
                        <input type="date" data-custom-end aria-describedby="workspace-custom-error" class="mt-1 min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-800 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
                    </label>
                    <button type="button" data-custom-apply class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2">Apply range</button>
                </div>
                <p id="workspace-custom-error" data-custom-error class="mt-2 hidden text-xs font-medium text-red-700" role="alert"></p>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-stone-100 pt-2.5 text-[11px] text-stone-500">
                <span data-workspace-range-label>This month</span>
                <span data-workspace-status class="font-medium text-stone-500" role="status" aria-live="polite">Loading analytics…</span>
            </div>
        </form>
    </div>

    <div data-workspace-error class="hidden items-start justify-between gap-3 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
        <p data-workspace-error-message>Unable to load analytics right now.</p>
        <button type="button" data-workspace-retry class="min-h-[44px] shrink-0 rounded-xl border border-red-300 bg-white px-3 text-xs font-semibold text-red-700 hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-400">Retry</button>
    </div>

    <div data-workspace-content class="space-y-4 transition-opacity sm:space-y-5">
        {{-- KPI band --}}
        <div class="analytics-reveal grid grid-cols-2 gap-3 lg:grid-cols-12" data-kpi-grid aria-live="polite" style="animation-delay: 80ms">
            <article class="analytics-hero relative col-span-2 overflow-hidden rounded-2xl border border-stone-800 p-4 text-white shadow-sm sm:p-5 lg:col-span-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-300">
                            <x-ui.icon name="coins" class="h-3.5 w-3.5" /> Revenue
                        </div>
                        <div data-kpi="revenue" class="mt-2 text-3xl font-black tracking-tight text-white tabular-nums sm:text-4xl">—</div>
                    </div>
                    <span data-kpi-delta="revenue" class="inline-flex items-center rounded-full border border-white/10 bg-white/10 px-2 py-1 text-[10px] font-bold text-stone-300">—</span>
                </div>
                <p class="mt-1 text-[11px] text-stone-400">Net of completed sale returns, compared with the previous period.</p>
                <div class="analytics-chart-surface relative mt-3 h-16">
                    <canvas id="workspaceRevenueSparkline" role="img" aria-label="Revenue trend sparkline"></canvas>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3 border-t border-white/10 pt-3">
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Transactions</div>
                        <div class="mt-0.5 flex flex-wrap items-baseline gap-1.5">
                            <span data-kpi="transactions" class="text-lg font-bold text-white tabular-nums">—</span>
                            <span data-kpi-delta-text="transactions" class="text-[10px] font-semibold text-stone-400"></span>
                        </div>
                    </div>
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Avg. basket</div>
                        <div class="mt-0.5 flex flex-wrap items-baseline gap-1.5">
                            <span data-kpi="average_basket" class="truncate text-sm font-bold text-white tabular-nums sm:text-lg">—</span>
                            <span data-kpi-delta-text="average_basket" class="text-[10px] font-semibold text-stone-400"></span>
                        </div>
                    </div>
                </div>
            </article>

            <article class="kpi-card analytics-reveal flex min-w-0 flex-col justify-between rounded-2xl border border-stone-200 bg-white p-3.5 shadow-sm sm:p-4 lg:col-span-2" data-kpi-card="gross_profit" data-tone="good" style="animation-delay: 110ms">
                <div class="flex items-center justify-between gap-2">
                    <span class="kpi-label text-[10px] font-bold uppercase tracking-[0.12em] text-stone-500">Gross profit</span>
                    <span class="h-2 w-2 rounded-full bg-emerald-500" aria-hidden="true"></span>
                </div>
                <div data-kpi="gross_profit" class="kpi-value mt-2 text-base font-black tracking-tight text-stone-900 tabular-nums sm:text-xl xl:text-2xl">—</div>
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    <span data-kpi-delta="gross_profit" class="inline-flex items-center rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-bold text-stone-600">—</span>
                    <span class="text-[10px] text-stone-400">vs previous</span>
                </div>
            </article>

            <article class="kpi-card analytics-reveal flex min-w-0 flex-col justify-between rounded-2xl border border-stone-200 bg-white p-3.5 shadow-sm sm:p-4 lg:col-span-2" data-kpi-card="net_profit" data-tone="good" style="animation-delay: 140ms">
                <div class="flex items-center justify-between gap-2">
                    <span class="kpi-label text-[10px] font-bold uppercase tracking-[0.12em] text-stone-500">Net profit</span>
                    <span class="h-2 w-2 rounded-full bg-sky-500" aria-hidden="true"></span>
                </div>
                <div data-kpi="net_profit" class="kpi-value mt-2 text-base font-black tracking-tight text-stone-900 tabular-nums sm:text-xl xl:text-2xl">—</div>
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    <span data-kpi-delta="net_profit" class="inline-flex items-center rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-bold text-stone-600">—</span>
                    <span class="text-[10px] text-stone-400">after expenses</span>
                </div>
            </article>

            <article class="kpi-card analytics-reveal flex min-w-0 flex-col justify-between rounded-2xl border border-stone-200 bg-white p-3.5 shadow-sm sm:p-4 lg:col-span-2" data-kpi-card="expenses" data-tone="ok" style="animation-delay: 170ms">
                <div class="flex items-center justify-between gap-2">
                    <span class="kpi-label text-[10px] font-bold uppercase tracking-[0.12em] text-stone-500">Expenses</span>
                    <span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span>
                </div>
                <div data-kpi="expenses" class="kpi-value mt-2 text-base font-black tracking-tight text-stone-900 tabular-nums sm:text-xl xl:text-2xl">—</div>
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    <span data-kpi-delta="expenses" class="inline-flex items-center rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-bold text-stone-600">—</span>
                    <span class="text-[10px] text-stone-400">lower is better</span>
                </div>
            </article>

            <article class="kpi-card analytics-reveal flex min-w-0 flex-col justify-between rounded-2xl border border-amber-200 bg-amber-50/70 p-3.5 shadow-sm sm:p-4 lg:col-span-2" data-kpi-card="low_stock" data-tone="ok" style="animation-delay: 200ms">
                <div class="flex items-center justify-between gap-2">
                    <span class="kpi-label text-[10px] font-bold uppercase tracking-[0.12em] text-stone-700">Low stock</span>
                    <span class="h-2 w-2 rounded-full bg-amber-500" aria-hidden="true"></span>
                </div>
                <div data-kpi="low_stock_count" class="kpi-value mt-2 text-base font-black tracking-tight text-stone-900 tabular-nums sm:text-xl xl:text-2xl">—</div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-1.5">
                    <span class="text-[10px] text-stone-600">At or below alert</span>
                    @can('access_products')
                        <a href="{{ route('products.index') }}" class="text-[10px] font-bold text-amber-900 underline decoration-amber-400 underline-offset-2 hover:text-amber-700">Review stock</a>
                    @endcan
                </div>
            </article>
        </div>

        {{-- AI insights --}}
        <div class="analytics-reveal" style="animation-delay: 230ms">
            <x-analytics.insights-card report-type="dashboard" preset="this_month" :channel="$channel" :embedded="true" />
        </div>

        {{-- Primary charts --}}
        <div class="grid gap-4 lg:grid-cols-3 sm:gap-5">
            <article class="analytics-reveal min-w-0 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm lg:col-span-2" style="animation-delay: 260ms">
                <div class="flex flex-wrap items-start justify-between gap-3 px-4 pt-4 sm:px-5 sm:pt-5">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-stone-900 sm:text-base">Revenue &amp; profit trend</h3>
                        <p data-trend-subtitle class="mt-0.5 text-xs text-stone-500">Loading trend…</p>
                    </div>
                    <div class="inline-flex rounded-xl border border-stone-200 bg-stone-50 p-1" role="group" aria-label="Trend view">
                        <button type="button" data-trend-view="performance" aria-pressed="true" class="min-h-[44px] rounded-lg bg-white px-3 text-[11px] font-bold text-stone-900 shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Performance</button>
                        <button type="button" data-trend-view="spending" aria-pressed="false" class="min-h-[44px] rounded-lg px-3 text-[11px] font-bold text-stone-500 transition hover:text-stone-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Spending</button>
                    </div>
                </div>
                <div class="px-4 pb-4 pt-3 sm:px-5 sm:pb-5">
                    <div data-trend-summary class="grid grid-cols-3 gap-2 rounded-xl border border-stone-100 bg-stone-50/80 p-2.5">
                        <div class="min-w-0">
                            <div class="text-[9px] font-bold uppercase tracking-wide text-stone-400">Revenue</div>
                            <div data-summary="revenue" class="mt-0.5 truncate text-xs font-bold text-stone-900 tabular-nums sm:text-sm">—</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-[9px] font-bold uppercase tracking-wide text-stone-400">Net profit</div>
                            <div data-summary="net_profit" class="mt-0.5 truncate text-xs font-bold text-stone-900 tabular-nums sm:text-sm">—</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-[9px] font-bold uppercase tracking-wide text-stone-400">Expenses</div>
                            <div data-summary="expenses" class="mt-0.5 truncate text-xs font-bold text-stone-900 tabular-nums sm:text-sm">—</div>
                        </div>
                    </div>
                    <div class="analytics-chart-surface relative mt-3 h-64 sm:h-72">
                        <canvas id="workspaceTrendChart" role="img" aria-label="Revenue, net profit and expenses trend chart"></canvas>
                        <div data-chart-overlay="trend" role="status" class="absolute inset-0 grid place-items-center rounded-xl bg-white/85 px-4 text-center text-xs font-medium text-stone-500">Loading chart…</div>
                    </div>
                    <details class="mt-2">
                        <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-xs font-semibold text-stone-600 hover:text-emerald-700">View data table</summary>
                        <div data-chart-table="trend" class="mt-1 max-h-64 overflow-auto rounded-xl border border-stone-100"></div>
                    </details>
                </div>
            </article>

            <article class="analytics-reveal min-w-0 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm lg:col-span-1" style="animation-delay: 290ms">
                <div class="px-4 pt-4 sm:px-5 sm:pt-5">
                    <h3 class="text-sm font-bold text-stone-900 sm:text-base">Payment mix</h3>
                    <p class="mt-0.5 text-xs text-stone-500">Completed sales by payment method.</p>
                </div>
                <div class="px-4 pb-4 pt-3 sm:px-5 sm:pb-5">
                    <div class="analytics-chart-surface relative h-56">
                        <canvas id="workspacePaymentChart" role="img" aria-label="Payment method mix doughnut chart"></canvas>
                        <div data-chart-overlay="payment" role="status" class="absolute inset-0 grid place-items-center rounded-xl bg-white/85 px-4 text-center text-xs font-medium text-stone-500">Loading chart…</div>
                    </div>
                    <ul data-payment-list class="mt-3 space-y-2.5">
                        <li class="text-xs text-stone-500">Loading payment mix…</li>
                    </ul>
                    <div data-payment-credit class="mt-3 hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900" role="status"></div>
                    <details class="mt-1">
                        <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-xs font-semibold text-stone-600 hover:text-emerald-700">View data table</summary>
                        <div data-chart-table="payment" class="mt-1 max-h-56 overflow-auto rounded-xl border border-stone-100"></div>
                    </details>
                </div>
            </article>
        </div>

        {{-- Peak & mix charts --}}
        <div class="grid gap-4 lg:grid-cols-3 sm:gap-5">
            <article class="analytics-reveal min-w-0 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm lg:col-span-2" style="animation-delay: 320ms">
                <div class="flex flex-wrap items-start justify-between gap-3 px-4 pt-4 sm:px-5 sm:pt-5">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-stone-900 sm:text-base">Busy periods</h3>
                        <p data-peak-subtitle class="mt-0.5 text-xs text-stone-500">Loading peak activity…</p>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
                            <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-700">Peak hour <span data-peak-hour>—</span></span>
                            <span class="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 font-semibold text-amber-800">Peak day <span data-peak-day>—</span></span>
                        </div>
                    </div>
                    <div class="inline-flex rounded-xl border border-stone-200 bg-stone-50 p-1" role="group" aria-label="Busy periods view">
                        <button type="button" data-peak-mode="hours" aria-pressed="true" class="min-h-[44px] rounded-lg bg-white px-3 text-[11px] font-bold text-stone-900 shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Hours</button>
                        <button type="button" data-peak-mode="weekdays" aria-pressed="false" class="min-h-[44px] rounded-lg px-3 text-[11px] font-bold text-stone-500 transition hover:text-stone-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Weekdays</button>
                    </div>
                </div>
                <div class="px-4 pb-4 pt-3 sm:px-5 sm:pb-5">
                    <div class="analytics-chart-surface relative h-60 sm:h-64">
                        <canvas id="workspacePeakChart" role="img" aria-label="Revenue by hour of day and weekday"></canvas>
                        <div data-chart-overlay="peak" role="status" class="absolute inset-0 grid place-items-center rounded-xl bg-white/85 px-4 text-center text-xs font-medium text-stone-500">Loading chart…</div>
                    </div>
                    <details class="mt-2">
                        <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-xs font-semibold text-stone-600 hover:text-emerald-700">View data table</summary>
                        <div data-chart-table="peak" class="mt-1 max-h-56 overflow-auto rounded-xl border border-stone-100"></div>
                    </details>
                </div>
            </article>

            <article class="analytics-reveal min-w-0 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm lg:col-span-1" style="animation-delay: 350ms">
                <div class="flex flex-wrap items-start justify-between gap-3 px-4 pt-4 sm:px-5 sm:pt-5">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-stone-900 sm:text-base">Sales mix</h3>
                        <p class="mt-0.5 text-xs text-stone-500">Revenue share and margin.</p>
                    </div>
                    <div class="analytics-scrollbar inline-flex max-w-full overflow-x-auto rounded-xl border border-stone-200 bg-stone-50 p-1" role="group" aria-label="Sales mix view">
                        <button type="button" data-mix-mode="channel" aria-pressed="true" class="min-h-[44px] shrink-0 rounded-lg bg-white px-2.5 text-[11px] font-bold text-stone-900 shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Channel</button>
                        <button type="button" data-mix-mode="categories" aria-pressed="false" class="min-h-[44px] shrink-0 rounded-lg px-2.5 text-[11px] font-bold text-stone-500 transition hover:text-stone-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Category</button>
                        <button type="button" data-mix-mode="units" aria-pressed="false" class="min-h-[44px] shrink-0 rounded-lg px-2.5 text-[11px] font-bold text-stone-500 transition hover:text-stone-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Unit</button>
                    </div>
                </div>
                <div class="px-4 pb-4 pt-3 sm:px-5 sm:pb-5">
                    <div class="analytics-chart-surface relative h-56">
                        <canvas id="workspaceMixChart" role="img" aria-label="Sales mix by channel, category or unit"></canvas>
                        <div data-chart-overlay="mix" role="status" class="absolute inset-0 grid place-items-center rounded-xl bg-white/85 px-4 text-center text-xs font-medium text-stone-500">Loading chart…</div>
                    </div>
                    <div data-mix-list class="mt-3 space-y-2">
                        <p class="text-xs text-stone-500">Loading mix…</p>
                    </div>
                    <details class="mt-1">
                        <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-xs font-semibold text-stone-600 hover:text-emerald-700">View data table</summary>
                        <div data-chart-table="mix" class="mt-1 max-h-56 overflow-auto rounded-xl border border-stone-100"></div>
                    </details>
                </div>
            </article>
        </div>

        {{-- Products & stock --}}
        <div class="grid gap-4 lg:grid-cols-3 sm:gap-5">
            <article class="analytics-reveal min-w-0 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm lg:col-span-2" style="animation-delay: 380ms">
                <div class="flex flex-wrap items-start justify-between gap-3 px-4 pt-4 sm:px-5 sm:pt-5">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-stone-900 sm:text-base">Top products</h3>
                        <p data-products-subtitle class="mt-0.5 text-xs text-stone-500">Loading product performance…</p>
                    </div>
                    <div class="inline-flex rounded-xl border border-stone-200 bg-stone-50 p-1" role="group" aria-label="Product ranking metric">
                        <button type="button" data-product-metric="revenue" aria-pressed="true" class="min-h-[44px] rounded-lg bg-white px-2.5 text-[11px] font-bold text-stone-900 shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Revenue</button>
                        <button type="button" data-product-metric="profit" aria-pressed="false" class="min-h-[44px] rounded-lg px-2.5 text-[11px] font-bold text-stone-500 transition hover:text-stone-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Profit</button>
                        <button type="button" data-product-metric="quantity" aria-pressed="false" class="min-h-[44px] rounded-lg px-2.5 text-[11px] font-bold text-stone-500 transition hover:text-stone-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Units</button>
                    </div>
                </div>
                <div class="px-4 pb-4 pt-3 sm:px-5 sm:pb-5">
                    <div class="analytics-chart-surface relative h-64 sm:h-72">
                        <canvas id="workspaceProductsChart" role="img" aria-label="Top products horizontal bar chart"></canvas>
                        <div data-chart-overlay="products" role="status" class="absolute inset-0 grid place-items-center rounded-xl bg-white/85 px-4 text-center text-xs font-medium text-stone-500">Loading chart…</div>
                    </div>
                    <details class="mt-2">
                        <summary class="inline-flex min-h-[44px] cursor-pointer items-center text-xs font-semibold text-stone-600 hover:text-emerald-700">View data table</summary>
                        <div data-chart-table="products" class="mt-1 max-h-64 overflow-auto rounded-xl border border-stone-100"></div>
                    </details>
                </div>
            </article>

            <article class="analytics-reveal min-w-0 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm lg:col-span-1" style="animation-delay: 410ms">
                <div class="flex flex-wrap items-start justify-between gap-3 px-4 pt-4 sm:px-5 sm:pt-5">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-stone-900 sm:text-base">Stock watch</h3>
                        <p class="mt-0.5 text-xs text-stone-500">Replenish or clear slow stock.</p>
                    </div>
                    <div class="inline-flex rounded-xl border border-stone-200 bg-stone-50 p-1" role="group" aria-label="Stock watch view">
                        <button type="button" data-stock-mode="low" aria-pressed="true" class="min-h-[44px] rounded-lg bg-white px-2.5 text-[11px] font-bold text-stone-900 shadow-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Low stock</button>
                        <button type="button" data-stock-mode="slow" aria-pressed="false" class="min-h-[44px] rounded-lg px-2.5 text-[11px] font-bold text-stone-500 transition hover:text-stone-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Slow movers</button>
                    </div>
                </div>
                <div class="px-4 pb-4 pt-3 sm:px-5 sm:pb-5">
                    <ul data-stock-list class="divide-y divide-stone-100">
                        <li class="py-2 text-xs text-stone-500 first:pt-0">Loading stock signals…</li>
                    </ul>
                    <p data-stock-footer class="mt-3 border-t border-stone-100 pt-3 text-[11px] text-stone-500"></p>
                </div>
            </article>
        </div>

        {{-- Cash & exceptions --}}
        <article class="analytics-reveal min-w-0 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm" style="animation-delay: 440ms">
            <div class="flex flex-wrap items-start justify-between gap-3 px-4 pt-4 sm:px-5 sm:pt-5">
                <div class="min-w-0">
                    <h3 class="text-sm font-bold text-stone-900 sm:text-base">Cash &amp; controls</h3>
                    <p class="mt-0.5 text-xs text-stone-500">Money movement and exception checks for the selected period.</p>
                </div>
                <span class="rounded-full border border-stone-200 bg-stone-50 px-2.5 py-1 text-[10px] font-semibold text-stone-500">Read-only</span>
            </div>
            <div class="px-4 pb-4 pt-4 sm:px-5 sm:pb-5">
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div class="min-w-0 rounded-xl border border-emerald-100 bg-emerald-50/50 p-3">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-emerald-800">Cash in</div>
                        <div data-cash="cash_in" class="mt-1 text-base font-black tracking-tight text-stone-900 tabular-nums sm:text-lg">—</div>
                        <p class="mt-1 text-[10px] leading-relaxed text-stone-500">Sale payments and purchase refunds.</p>
                    </div>
                    <div class="min-w-0 rounded-xl border border-amber-100 bg-amber-50/50 p-3">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-amber-800">Cash out</div>
                        <div data-cash="cash_out" class="mt-1 text-base font-black tracking-tight text-stone-900 tabular-nums sm:text-lg">—</div>
                        <p class="mt-1 text-[10px] leading-relaxed text-stone-500">Purchases, sale refunds and expenses.</p>
                    </div>
                    <div class="min-w-0 rounded-xl border border-sky-100 bg-sky-50/50 p-3">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-sky-800">Net cash</div>
                        <div data-cash="net_cash" class="mt-1 text-base font-black tracking-tight text-stone-900 tabular-nums sm:text-lg">—</div>
                        <p class="mt-1 text-[10px] leading-relaxed text-stone-500">Cash in minus cash out.</p>
                    </div>
                    <div class="min-w-0 rounded-xl border border-rose-100 bg-rose-50/50 p-3">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-rose-800">Open credit</div>
                        <div data-cash="open_credit" class="mt-1 text-base font-black tracking-tight text-stone-900 tabular-nums sm:text-lg">—</div>
                        <p data-cash="open_credit_note" class="mt-1 text-[10px] leading-relaxed text-stone-500">Sales with an unpaid balance.</p>
                    </div>
                </div>

                <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
                    <div class="rounded-xl border border-stone-100 bg-stone-50/70 px-3 py-2.5">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Voids</div>
                        <div data-exception="voids" class="mt-0.5 text-xs font-bold text-stone-900 tabular-nums">—</div>
                        <div data-exception-amount="voids" class="mt-0.5 text-[10px] text-stone-500 tabular-nums">—</div>
                    </div>
                    <div class="rounded-xl border border-stone-100 bg-stone-50/70 px-3 py-2.5">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Sale returns</div>
                        <div data-exception="sale_returns" class="mt-0.5 text-xs font-bold text-stone-900 tabular-nums">—</div>
                        <div data-exception-amount="sale_returns" class="mt-0.5 text-[10px] text-stone-500 tabular-nums">—</div>
                    </div>
                    <div class="rounded-xl border border-stone-100 bg-stone-50/70 px-3 py-2.5">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Purchase returns</div>
                        <div data-exception="purchase_returns" class="mt-0.5 text-xs font-bold text-stone-900 tabular-nums">—</div>
                        <div data-exception-amount="purchase_returns" class="mt-0.5 text-[10px] text-stone-500 tabular-nums">—</div>
                    </div>
                    <div class="rounded-xl border border-stone-100 bg-stone-50/70 px-3 py-2.5">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Stock adjustments</div>
                        <div data-exception="adjustments" class="mt-0.5 text-xs font-bold text-stone-900 tabular-nums">—</div>
                        <div data-exception-amount="adjustments" class="mt-0.5 text-[10px] text-stone-500 tabular-nums">—</div>
                    </div>
                    <div class="rounded-xl border border-stone-100 bg-stone-50/70 px-3 py-2.5">
                        <div class="text-[10px] font-bold uppercase tracking-wide text-stone-400">Discounts</div>
                        <div data-exception="discounts" class="mt-0.5 text-xs font-bold text-stone-900 tabular-nums">—</div>
                        <div data-exception-amount="discounts" class="mt-0.5 text-[10px] text-stone-500 tabular-nums">—</div>
                    </div>
                </div>
            </div>
        </article>
    </div>
</section>
