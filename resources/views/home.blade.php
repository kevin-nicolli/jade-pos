@extends('layouts.app')

@section('title', 'Launcher')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item active">Launcher</li>
    </ol>
@endsection

@section('content')
    @php
        $brandLogo = brand_logo_url();
        try { $launcherSettings = settings(); } catch (\Throwable $exception) { $launcherSettings = null; }
        $companyName = $launcherSettings?->company_name ?: 'Jade POS';

        $toneIcon = [
            'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-100',
            'sky' => 'bg-sky-50 text-sky-700 border-sky-100',
            'violet' => 'bg-violet-50 text-violet-700 border-violet-100',
            'amber' => 'bg-amber-50 text-amber-800 border-amber-100',
            'rose' => 'bg-rose-50 text-rose-700 border-rose-100',
            'stone' => 'bg-stone-100 text-stone-700 border-stone-200',
        ];
        $toneDot = [
            'emerald' => 'bg-emerald-500',
            'sky' => 'bg-sky-500',
            'violet' => 'bg-violet-500',
            'amber' => 'bg-amber-500',
            'rose' => 'bg-rose-500',
            'stone' => 'bg-stone-400',
        ];

        $groups = [
            [
                'title' => 'Sales & counter',
                'tone' => 'emerald',
                'items' => [
                    ['name' => 'Point of Sale', 'desc' => 'Open POS to ring up a sale and take payment', 'route' => 'app.pos.index', 'icon' => 'barcode', 'tone' => 'emerald', 'permission' => 'create_pos_sales', 'condition' => $posEnabled, 'keywords' => 'pos point of sale checkout cashier barcode counter'],
                    ['name' => 'Sales', 'desc' => 'View sales, payments and invoices', 'route' => 'sales.index', 'icon' => 'cart', 'tone' => 'emerald', 'permission' => 'access_sales', 'keywords' => 'sales orders invoices payments receipts'],
                    ['name' => 'Held Sales', 'desc' => 'Resume paused POS orders', 'route' => 'app.pos.held', 'icon' => 'inbox', 'tone' => 'amber', 'permission' => 'access_sales', 'keywords' => 'held pause resume pending pos'],
                    ['name' => 'Sale Returns', 'desc' => 'Process customer returns and refunds', 'route' => 'sale-returns.index', 'icon' => 'return', 'tone' => 'rose', 'permission' => 'access_sale_returns', 'keywords' => 'sale returns refunds customer'],
                    ['name' => 'Quotations', 'desc' => 'Create quotes and convert to sales', 'route' => 'quotations.index', 'icon' => 'document', 'tone' => 'violet', 'permission' => 'access_quotations', 'keywords' => 'quotation quote estimate'],
                ],
            ],
            [
                'title' => 'Inventory',
                'tone' => 'sky',
                'items' => [
                    ['name' => 'Products', 'desc' => 'Catalog, pricing and stock levels', 'route' => 'products.index', 'icon' => 'package', 'tone' => 'sky', 'permission' => 'access_products', 'keywords' => 'products catalog items price stock'],
                    ['name' => 'Catalog Import', 'desc' => 'Review and import product lists', 'route' => 'admin.products.import-review.index', 'icon' => 'download', 'tone' => 'emerald', 'permission' => 'access_products', 'keywords' => 'catalog import csv upload products'],
                    ['name' => 'Categories', 'desc' => 'Organize products into groups', 'route' => 'product-categories.index', 'icon' => 'tags', 'tone' => 'amber', 'permission' => 'access_product_categories', 'keywords' => 'categories groups tags product'],
                    ['name' => 'Print Barcode', 'desc' => 'Print product barcode labels', 'route' => 'barcode.print', 'icon' => 'barcode', 'tone' => 'stone', 'permission' => 'print_barcodes', 'keywords' => 'barcode label print stickers'],
                    ['name' => 'Stock Adjustments', 'desc' => 'Record stock increases and reductions', 'route' => 'adjustments.index', 'icon' => 'clipboard', 'tone' => 'amber', 'permission' => 'access_adjustments', 'keywords' => 'stock adjustment inventory count damage'],
                ],
            ],
            [
                'title' => 'Purchases & people',
                'tone' => 'violet',
                'items' => [
                    ['name' => 'Purchases', 'desc' => 'Supplier orders and purchase payments', 'route' => 'purchases.index', 'icon' => 'truck', 'tone' => 'sky', 'permission' => 'access_purchases', 'keywords' => 'purchases purchase orders supplier restock'],
                    ['name' => 'Purchase Returns', 'desc' => 'Return items to suppliers', 'route' => 'purchase-returns.index', 'icon' => 'return', 'tone' => 'amber', 'permission' => 'access_purchase_returns', 'keywords' => 'purchase returns supplier refund'],
                    ['name' => 'Customers', 'desc' => 'Customer records and balances', 'route' => 'customers.index', 'icon' => 'users', 'tone' => 'emerald', 'permission' => 'access_customers', 'keywords' => 'customers clients utang credit people'],
                    ['name' => 'Utang', 'desc' => 'All-time customer balances, running ledger and payments', 'route' => 'utang.index', 'icon' => 'coins', 'tone' => 'amber', 'permission' => 'access_customers', 'keywords' => 'utang credit customers balances ledger payments people'],
                    ['name' => 'Suppliers', 'desc' => 'Manage supplier contacts', 'route' => 'suppliers.index', 'icon' => 'truck', 'tone' => 'violet', 'permission' => 'access_suppliers', 'keywords' => 'suppliers vendors people contacts'],
                ],
            ],
            [
                'title' => 'Finance & insights',
                'tone' => 'amber',
                'items' => [
                    ['name' => 'Expenses', 'desc' => 'Track operating costs', 'route' => 'expenses.index', 'icon' => 'wallet', 'tone' => 'rose', 'permission' => 'access_expenses', 'keywords' => 'expenses costs bills spending'],
                    ['name' => 'Reports', 'desc' => 'Sales, purchases, payments and profit', 'route' => 'sales-report.index', 'icon' => 'chart', 'tone' => 'emerald', 'permission' => 'access_reports', 'keywords' => 'reports analytics sales purchases payments summary'],
                    ['name' => 'Profit / Loss', 'desc' => 'Margins, net profit and Ask Your Data', 'route' => 'profit-loss-report.index', 'icon' => 'chart', 'tone' => 'sky', 'permission' => 'access_reports', 'keywords' => 'profit loss margin ask your data ai analytics'],
                ],
            ],
            [
                'title' => 'System',
                'tone' => 'stone',
                'items' => [
                    ['name' => 'Settings', 'desc' => 'Store, POS, company and mail options', 'route' => 'settings.index', 'icon' => 'settings', 'tone' => 'stone', 'permission' => 'access_settings', 'keywords' => 'settings store pos company mail logo ai'],
                    ['name' => 'Users', 'desc' => 'Staff accounts and access', 'route' => 'users.index', 'icon' => 'user', 'tone' => 'sky', 'permission' => 'access_user_management', 'keywords' => 'users staff accounts login'],
                    ['name' => 'Roles & Permissions', 'desc' => 'Control what each role can open', 'route' => 'roles.index', 'icon' => 'shield', 'tone' => 'violet', 'permission' => 'access_user_management', 'keywords' => 'roles permissions access security'],
                    ['name' => 'Units', 'desc' => 'Measure products by piece, box or weight', 'route' => 'units.index', 'icon' => 'ruler', 'tone' => 'amber', 'permission' => 'access_units', 'keywords' => 'units measurement conversion weight'],
                    ['name' => 'Currencies', 'desc' => 'Currency symbols and formatting', 'route' => 'currencies.index', 'icon' => 'coins', 'tone' => 'emerald', 'permission' => 'access_currencies', 'keywords' => 'currencies money symbol exchange'],
                ],
            ],
        ];

        $user = auth()->user();
        $groups = array_values(array_filter(array_map(function ($group) use ($user) {
            $group['items'] = array_values(array_filter($group['items'], function ($item) use ($user) {
                if (!empty($item['condition']) && !$item['condition']) {
                    return false;
                }
                if (!empty($item['permission']) && !$user?->can($item['permission'])) {
                    return false;
                }
                return \Illuminate\Support\Facades\Route::has($item['route']);
            }));

            return $group['items'] ? $group : null;
        }, $groups)));

        $totalModules = array_sum(array_map(fn ($group) => count($group['items']), $groups));
        $greeting = $greeting ?? 'Hello';
        $lowStockCount = (int) ($snapshot['low_stock_count'] ?? 0);
        $lowStockTone = $lowStockCount === 0 ? 'emerald' : ($lowStockCount <= 2 ? 'amber' : 'red');
        $lowStockHint = $lowStockCount === 0 ? 'All stock levels are healthy' : 'At or below alert quantity';
        $heldCount = (int) ($snapshot['held_sales_count'] ?? 0);
    @endphp

    <div class="space-y-5" data-launcher-root>
        {{-- Hero --}}
        <section class="analytics-hero relative overflow-hidden rounded-2xl border border-stone-800 p-5 text-white shadow-sm sm:p-6" aria-label="Welcome">
            @if($brandLogo)
                <img src="{{ $brandLogo }}" alt="" aria-hidden="true" class="pointer-events-none absolute -right-6 top-1/2 h-56 w-56 -translate-y-1/2 object-contain opacity-10" />
            @endif
            <div class="pointer-events-none absolute -left-10 -top-16 h-48 w-48 rounded-full bg-emerald-500/20 blur-3xl" aria-hidden="true"></div>
            <div class="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                <div class="min-w-0">
                    <div class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.14em] text-emerald-200">
                        @if($brandLogo)
                            <img src="{{ $brandLogo }}" alt="" class="h-4 w-4 object-contain" />
                        @endif
                        <span>{{ $companyName }}</span>
                        <span class="text-white/30" aria-hidden="true">·</span>
                        <span class="text-stone-300">{{ now()->format('l, F j, Y') }}</span>
                    </div>
                    <p class="mt-3 text-sm font-medium text-emerald-300">{{ $greeting }},</p>
                    <h1 class="mt-0.5 text-2xl font-black tracking-tight text-white sm:text-3xl">{{ $user->name }}</h1>
                    <p class="mt-1.5 max-w-xl text-xs leading-relaxed text-stone-300 sm:text-sm">Pick a module below, or search to jump straight to the page you need.</p>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    @if($posEnabled)
                        @can('create_pos_sales')
                            <a href="{{ route('app.pos.index') }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-emerald-500 px-4 text-sm font-bold text-stone-950 shadow-sm transition hover:bg-emerald-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300 focus-visible:ring-offset-2 focus-visible:ring-offset-stone-900">
                                <x-ui.icon name="barcode" class="h-5 w-5" /> Open POS
                            </a>
                        @endcan
                    @endif
                    @can('access_dashboard')
                        <a href="{{ route('dashboard') }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 text-sm font-semibold text-white transition hover:bg-white/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
                            <x-ui.icon name="dashboard" class="h-4 w-4" /> Dashboard
                        </a>
                    @endcan
                    @can('access_reports')
                        <a href="{{ route('profit-loss-report.index') }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-4 text-sm font-semibold text-white transition hover:bg-white/15 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
                            <x-ui.icon name="chart" class="h-4 w-4" /> Reports
                        </a>
                    @endcan
                </div>
            </div>
        </section>

        {{-- Snapshot --}}
        @if($snapshot)
            <section aria-label="Store snapshot" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @can('show_total_stats')
                    <x-ui.stat label="Sales today" :value="format_currency($snapshot['today_revenue'])" icon="coins" tone="emerald"
                        :hint="$snapshot['today_transactions'] . ' completed ' . ($snapshot['today_transactions'] === 1 ? 'sale' : 'sales') . ' today'" class="launcher-card analytics-reveal" />
                    <x-ui.stat label="Net profit today" :value="format_currency($snapshot['today_net_profit'])" icon="chart" :tone="$snapshot['today_net_profit'] < 0 ? 'red' : 'violet'"
                        :hint="$snapshot['today_net_profit'] < 0 ? 'Loss so far today' : 'After expenses today'" class="launcher-card analytics-reveal" style="animation-delay: 40ms" />
                @else
                    @can('access_sales')
                        <x-ui.stat label="Sales today" :value="(string) $snapshot['today_transactions']" icon="cart" tone="emerald" hint="Completed sales today" class="launcher-card analytics-reveal" />
                    @endcan
                @endcan
                @can('access_products')
                    <a href="{{ route('products.index') }}" class="block rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                        <x-ui.stat label="Low stock" :value="(string) $lowStockCount" icon="alert" :tone="$lowStockTone" :hint="$lowStockHint" class="launcher-card analytics-reveal h-full" style="animation-delay: 80ms" />
                    </a>
                @endcan
                @can('access_sales')
                    <a href="{{ route('app.pos.held') }}" class="block rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                        <x-ui.stat label="Held sales" :value="(string) $heldCount" icon="inbox" :tone="$heldCount > 0 ? 'amber' : 'emerald'"
                            :hint="$heldCount > 0 ? 'Waiting to be resumed' : 'No paused orders'" class="launcher-card analytics-reveal h-full" style="animation-delay: 120ms" />
                    </a>
                @endcan
            </section>
        @endif

        {{-- Search --}}
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-md">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-stone-400">
                    <x-ui.icon name="search" class="h-4 w-4" />
                </span>
                <input id="launcher-search" type="search" data-launcher-search autocomplete="off"
                       placeholder="Search modules, e.g. stock, invoice, users…"
                       aria-label="Search modules" aria-controls="launcher-modules"
                       class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white pl-10 pr-20 text-sm text-stone-900 shadow-sm placeholder:text-stone-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/25" />
                <button type="button" data-launcher-clear class="absolute inset-y-0 right-2 my-auto hidden h-9 rounded-lg px-2.5 text-xs font-semibold text-stone-500 hover:bg-stone-100 hover:text-stone-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Clear</button>
            </div>
            <p class="text-xs font-medium text-stone-500" data-launcher-count role="status" aria-live="polite">{{ $totalModules }} modules ready · press / to search</p>
        </div>

        {{-- Module groups --}}
        <div id="launcher-modules" class="space-y-5">
            @forelse($groups as $groupIndex => $group)
                <section class="space-y-2.5" data-launcher-group aria-label="{{ $group['title'] }}">
                    <h2 class="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.14em] text-stone-500">
                        <span class="h-1.5 w-1.5 rounded-full {{ $toneDot[$group['tone']] ?? 'bg-stone-400' }}" aria-hidden="true"></span>
                        {{ $group['title'] }}
                    </h2>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach($group['items'] as $itemIndex => $item)
                            @php $delay = min(360, 40 + (($groupIndex * 60) + ($itemIndex * 30))); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="launcher-card analytics-reveal group relative flex min-h-[92px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm hover:border-emerald-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                               style="animation-delay: {{ $delay }}ms"
                               data-launcher-item
                               data-launcher-label="{{ $item['name'] }}"
                               data-launcher-keywords="{{ $item['name'] }} {{ $item['desc'] }} {{ $item['keywords'] }}">
                                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl border {{ $toneIcon[$item['tone']] ?? $toneIcon['stone'] }}">
                                    <x-ui.icon :name="$item['icon']" class="h-5 w-5" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-bold text-stone-900 transition-colors group-hover:text-emerald-700">{{ $item['name'] }}</span>
                                    <span class="mt-0.5 block text-xs leading-relaxed text-stone-500">{{ $item['desc'] }}</span>
                                </span>
                                <span class="launcher-arrow mt-1 shrink-0 text-emerald-700"><x-ui.icon name="chevron-right" class="h-4 w-4" /></span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @empty
                <x-ui.card>
                    <x-ui.empty-state title="No modules available" description="Your account does not have access to any launcher modules yet. Ask an administrator for access." icon="shield" />
                </x-ui.card>
            @endforelse
        </div>

        <div data-launcher-empty class="hidden">
            <x-ui.card>
                <x-ui.empty-state title="No matching modules" description="Try a different word, or clear the search to see every module." icon="search">
                    <button type="button" data-launcher-clear class="btn btn-secondary btn-sm">Clear search</button>
                </x-ui.empty-state>
            </x-ui.card>
        </div>
    </div>
@endsection
