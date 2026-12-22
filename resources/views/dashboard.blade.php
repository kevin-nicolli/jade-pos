@extends('layouts.app')

@section('title', 'Dashboard')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Dashboard</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-5" data-dashboard-charts
         data-channel="{{ $channel ?? 'all' }}"
         data-sales-purchases-url="{{ route('sales-purchases.chart') }}"
         data-current-month-url="{{ route('current-month.chart') }}"
         data-payment-flow-url="{{ route('payment-flow.chart') }}">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold text-stone-900 sm:text-xl">Store overview</h2>
                <p class="mt-0.5 text-xs text-stone-500">Key numbers for {{ now()->format('F Y') }} and quick access to daily operations.</p>
            </div>
            <div class="flex flex-wrap items-end gap-2">
                @can('access_products')
                    <a href="{{ route('products.create') }}" class="btn btn-secondary"><x-ui.icon name="plus" class="h-4 w-4" /> Product</a>
                @endcan
                @can('access_sales')
                    <a href="{{ route('sales.create') }}" class="btn btn-secondary"><x-ui.icon name="plus" class="h-4 w-4" /> Sale</a>
                @endcan
                <a href="{{ route('app.pos.index') }}" class="btn btn-primary"><x-ui.icon name="cart" class="h-4 w-4" /> Open POS</a>
            </div>
        </div>

        <x-analytics.health-card :health="$health ?? []" class="analytics-reveal" />

        @can('access_reports')
            <x-analytics.workspace :channel="$channel" />
        @else
            @can('show_total_stats')
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <x-ui.stat label="Revenue" :value="format_currency($revenue)" icon="coins" tone="emerald"
                        :hint="($revenue >= $prev_revenue ? '+' : '') . format_currency($revenue - $prev_revenue) . ' vs last month'" />
                    <x-ui.stat label="Sales Return" :value="format_currency($sale_returns)" icon="return" tone="amber" hint="Completed sale returns" />
                    <x-ui.stat label="Purchases Return" :value="format_currency($purchase_returns)" icon="truck" tone="sky" hint="Completed purchase returns" />
                    <x-ui.stat label="Profit" :value="format_currency($profit)" icon="chart" tone="violet"
                        :hint="($profit >= $prev_profit ? '+' : '') . format_currency($profit - $prev_profit) . ' vs last month'" />
                </div>
            @endcan

            <div class="grid gap-5 lg:grid-cols-3">
                @can('show_month_overview')
                    <x-ui.card title="Overview of {{ now()->format('F Y') }}" subtitle="Sales, purchases and expenses this month." class="{{ auth()->user()->can('show_weekly_sales_purchases') ? 'lg:col-span-1' : 'lg:col-span-3' }}">
                        <div class="relative h-64"><canvas id="currentMonthChart"></canvas></div>
                    </x-ui.card>
                @endcan
                @can('show_weekly_sales_purchases')
                    <x-ui.card title="Last 7 Days" subtitle="Sales, purchases and expenses." class="{{ auth()->user()->can('show_month_overview') ? 'lg:col-span-2' : 'lg:col-span-3' }}">
                        <div class="relative h-64 sm:h-72"><canvas id="salesPurchasesChart"></canvas></div>
                    </x-ui.card>
                @endcan
            </div>

            @can('show_monthly_cashflow')
                <x-ui.card title="Monthly Cash Flow" subtitle="Payments sent and received over the last 12 months.">
                    <div class="relative h-64 sm:h-80"><canvas id="paymentChart"></canvas></div>
                </x-ui.card>
            @endcan
        @endcan

        @if(!empty($pinnedCharts))
            <section class="space-y-3" data-pinned-charts aria-label="Pinned analytics charts">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-stone-900 sm:text-lg">Pinned charts</h2>
                        <p class="mt-0.5 text-xs text-stone-500">Saved from Ask Your Data on the Reports pages.</p>
                    </div>
                    @can('access_reports')
                        <a href="{{ route('profit-loss-report.index') }}" class="btn btn-secondary btn-sm"><x-ui.icon name="chart" class="h-4 w-4" /> Ask Your Data</a>
                    @endcan
                </div>
                <div class="grid gap-5 lg:grid-cols-2">
                    @foreach($pinnedCharts as $pin)
                        <x-analytics.chart-card :title="$pin['title']" subtitle="Pinned from Ask Your Data" :spec="$pin['chart_spec']" class="min-w-0">
                            <x-slot:actions>
                                <form method="POST" action="{{ route('analytics.unpin') }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="id" value="{{ $pin['id'] ?? '' }}">
                                    <button type="submit" class="btn btn-secondary btn-sm" aria-label="Remove {{ $pin['title'] }} from dashboard">Remove</button>
                                </form>
                            </x-slot:actions>
                        </x-analytics.chart-card>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="grid gap-5 lg:grid-cols-2">
            @can('show_top_categories')
                <x-ui.card title="Top Product Categories" subtitle="{{ now()->format('F Y') }}">
                    @if($top_categories->count())
                        <div class="admin-table-wrap">
                            <table>
                                <thead><tr><th>Category</th><th class="text-right">Sales</th><th class="text-right">Profit</th></tr></thead>
                                <tbody>
                                @foreach($top_categories as $index => $category)
                                    <tr>
                                        <td class="font-medium text-stone-900">{{ $index + 1 }}. {{ $category->category_name }}</td>
                                        <td class="text-right tabular-nums">{{ format_currency($category->total_sales / 100) }}</td>
                                        <td class="text-right font-semibold tabular-nums">{{ format_currency($category->profit / 100) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <x-ui.empty-state title="No category sales yet" description="Completed sales this month will appear here." />
                    @endif
                </x-ui.card>
            @endcan
            @can('show_top_products')
                <x-ui.card title="Top Products" subtitle="{{ now()->format('F Y') }}">
                    @if($top_products->count())
                        <div class="admin-table-wrap">
                            <table>
                                <thead><tr><th>Product</th><th class="text-right">Sales</th><th class="text-right">Profit</th><th class="text-right">Qty Sold</th></tr></thead>
                                <tbody>
                                @foreach($top_products as $index => $product)
                                    <tr>
                                        <td><a href="{{ route('products.show', $product->id) }}" class="font-semibold text-emerald-700 hover:underline">{{ $index + 1 }}. {{ $product->product_name }}</a></td>
                                        <td class="text-right tabular-nums">{{ format_currency($product->total_sales / 100) }}</td>
                                        <td class="text-right tabular-nums">{{ format_currency($product->profit / 100) }}</td>
                                        <td class="text-right tabular-nums">{{ $product->total_quantity . ' ' . $product->product_unit }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <x-ui.empty-state title="No product sales yet" description="Completed sales this month will appear here." />
                    @endif
                </x-ui.card>
            @endcan
        </div>

        <div class="grid gap-5 lg:grid-cols-3">
            @can('access_products')
                <x-ui.card title="Low Stock Alerts" subtitle="Products at or below alert quantity." class="lg:col-span-1">
                    <x-slot:actions><a href="{{ route('products.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">View all</a></x-slot:actions>
                    @if($lowStockProducts->count())
                        <ul class="divide-y divide-stone-100">
                            @foreach($lowStockProducts as $product)
                                <li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                    <div class="min-w-0">
                                        <a href="{{ route('products.show', $product->id) }}" class="block truncate text-sm font-semibold text-stone-900 hover:text-emerald-700">{{ $product->product_name }}</a>
                                        <div class="text-[11px] text-stone-500">{{ $product->product_code }}</div>
                                    </div>
                                    <x-ui.badge variant="amber" dot>{{ $product->product_quantity . ' ' . $product->product_unit }}</x-ui.badge>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <x-ui.empty-state title="Stock levels are healthy" description="No products are below their alert quantity." icon="check" />
                    @endif
                </x-ui.card>
            @endcan

            @can('access_sales')
                <x-ui.card title="Recent Transactions" subtitle="Latest sales recorded." class="lg:col-span-1">
                    @if($recentSales->count())
                        <ul class="divide-y divide-stone-100">
                            @foreach($recentSales as $sale)
                                <li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                    <div class="min-w-0">
                                        <a href="{{ route('sales.show', $sale) }}" class="block truncate text-sm font-semibold text-stone-900 hover:text-emerald-700">{{ $sale->reference }}</a>
                                        <div class="text-[11px] text-stone-500">{{ $sale->customer_name ?: 'Walk-in customer' }} · {{ \Carbon\Carbon::parse($sale->date)->format('d M, Y') }}</div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-sm font-bold text-stone-900 tabular-nums">{{ format_currency($sale->total_amount) }}</div>
                                        <x-ui.badge variant="{{ strtolower($sale->status) === 'completed' ? 'emerald' : (strtolower($sale->status) === 'shipped' ? 'sky' : 'amber') }}">{{ $sale->status }}</x-ui.badge>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <x-ui.empty-state title="No recent sales" description="New sales will appear here." icon="cart" />
                    @endif
                </x-ui.card>
            @endcan

            <x-ui.card title="POS, Sync & Backup" subtitle="Offline checkout and data safety." class="lg:col-span-1">
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div>
                            <div class="text-sm font-semibold text-stone-900">Held sales</div>
                            <div class="text-xs text-stone-500">Orders waiting to be resumed</div>
                        </div>
                        <a href="{{ route('app.pos.held') }}" class="btn btn-secondary btn-sm">{{ $heldSalesCount }} held</a>
                    </div>
                    <p class="text-xs leading-relaxed text-stone-500">
                        The POS keeps selling offline and queues records for sync. Full backup, CSV exports and backup import live in the POS <strong>Backup &amp; Data</strong> sheet.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('settings.index') }}" class="btn btn-secondary"><x-ui.icon name="settings" class="h-4 w-4" /> Settings</a>
                    </div>
                </div>
            </x-ui.card>
        </div>
    </div>
@endsection

@push('page_scripts')
    @if(!auth()->user()->can('access_reports'))
        @vite('resources/js/chart-config.js')
    @endif
    @vite('resources/js/analytics.js')
@endpush
