@extends('layouts.app')

@section('title', 'Home')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item active">Home</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-5">
        <div class="rounded-2xl border border-stone-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-sm font-medium text-emerald-700">{{ $greeting }},</p>
                    <h1 class="mt-0.5 text-2xl font-bold tracking-tight text-stone-900">{{ auth()->user()->name }}</h1>
                    <p class="mt-1 text-sm text-stone-500">Choose a module to get started.</p>
                </div>
                @can('create_pos_sales')
                    <a href="{{ route('app.pos.index') }}" class="btn btn-primary min-h-[48px]"><x-ui.icon name="barcode" class="h-5 w-5" /> Open POS</a>
                @endcan
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @can('access_dashboard')
                <a href="{{ route('dashboard') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700"><x-ui.icon name="dashboard" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Dashboard</span><span class="mt-0.5 block text-xs text-stone-500">KPIs, charts and low-stock alerts</span></span>
                </a>
            @endcan
            @can('access_sales')
                <a href="{{ route('sales.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700"><x-ui.icon name="cart" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Sales</span><span class="mt-0.5 block text-xs text-stone-500">View sales, payments and invoices</span></span>
                </a>
            @endcan
            @can('access_products')
                <a href="{{ route('products.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700"><x-ui.icon name="package" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Products</span><span class="mt-0.5 block text-xs text-stone-500">Catalog, pricing and stock levels</span></span>
                </a>
            @endcan
            @can('access_adjustments')
                <a href="{{ route('adjustments.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-700"><x-ui.icon name="clipboard" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Stock Adjustments</span><span class="mt-0.5 block text-xs text-stone-500">Record stock increases and reductions</span></span>
                </a>
            @endcan
            @can('access_quotations')
                <a href="{{ route('quotations.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-violet-50 text-violet-700"><x-ui.icon name="document" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Quotations</span><span class="mt-0.5 block text-xs text-stone-500">Create quotes and convert to sales</span></span>
                </a>
            @endcan
            @can('access_purchases')
                <a href="{{ route('purchases.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-sky-50 text-sky-700"><x-ui.icon name="truck" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Purchases</span><span class="mt-0.5 block text-xs text-stone-500">Supplier orders and purchase payments</span></span>
                </a>
            @endcan
            @can('access_purchase_returns')
                <a href="{{ route('purchase-returns.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-700"><x-ui.icon name="return" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Purchase Returns</span><span class="mt-0.5 block text-xs text-stone-500">Return items to suppliers</span></span>
                </a>
            @endcan
            @can('access_sale_returns')
                <a href="{{ route('sale-returns.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700"><x-ui.icon name="return" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Sale Returns</span><span class="mt-0.5 block text-xs text-stone-500">Process customer returns and refunds</span></span>
                </a>
            @endcan
            @can('access_expenses')
                <a href="{{ route('expenses.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700"><x-ui.icon name="wallet" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Expenses</span><span class="mt-0.5 block text-xs text-stone-500">Track operating costs</span></span>
                </a>
            @endcan
            @can('access_reports')
                <a href="{{ route('sales-report.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-stone-100 text-stone-700"><x-ui.icon name="chart" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Reports</span><span class="mt-0.5 block text-xs text-stone-500">Sales, purchases, payments and profit</span></span>
                </a>
            @endcan
            @can('access_settings')
                <a href="{{ route('settings.index') }}" class="group flex min-h-[96px] items-start gap-3 rounded-2xl border border-stone-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-stone-100 text-stone-700"><x-ui.icon name="settings" class="h-5 w-5" /></span>
                    <span class="min-w-0"><span class="block text-sm font-bold text-stone-900 group-hover:text-emerald-700">Settings</span><span class="mt-0.5 block text-xs text-stone-500">Store, POS, company and mail options</span></span>
                </a>
            @endcan
        </div>
    </div>
@endsection
