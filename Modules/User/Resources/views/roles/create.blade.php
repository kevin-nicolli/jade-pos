@extends('layouts.app')

@section('title', 'Create Role')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('roles.index') }}">Roles & Permissions</a></li>
        <li class="breadcrumb-item active">Create</li>
    </ol>
@endsection

@section('content')
<form action="{{ route('roles.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        
        <x-ui.card title="Role Details" subtitle="Name the role and select its permissions.">
            <x-ui.input label="Role Name" name="name" required :value="null" placeholder="e.g. Cashier" />
        </x-ui.card>

        <x-ui.card title="Permissions" subtitle="Choose what this role can access.">
            <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-semibold text-stone-800">
                    <input type="checkbox" id="select-all" class="h-5 w-5 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500">
                    Give All Permissions
                </label>
                <div class="relative w-full sm:max-w-xs">
                    <input type="search" id="permission-search" placeholder="Search permissions..." aria-label="Search permissions" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm placeholder:text-stone-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>
            </div>
            @error('permissions')<p class="mb-3 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            <div class="grid gap-4 lg:grid-cols-2" id="permissions-grid">
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Dashboard</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_dashboard" {{ old('access_dashboard') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access Dashboard</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_total_stats" {{ old('show_total_stats') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Total Stats</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_notifications" {{ old('show_notifications') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Notifications</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_month_overview" {{ old('show_week_overview') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Week Overview</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_month_overview" {{ old('show_month_overview') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Month Overview</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-5" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_weekly_sales_purchases" {{ old('show_weekly_sales_purchases') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Weekly Sales & Purchases</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-6" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_monthly_cashflow" {{ old('show_monthly_cashflow') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Monthly Cashflow</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-7" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_top_categories" {{ old('show_top_categories') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Top Categories</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-dashboard-8" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_top_products" {{ old('show_top_products') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Top Products</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">User Mangement</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-user-mangement-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_user_management" {{ old('access_user_management') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-user-mangement-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_own_profile" {{ old('edit_own_profile') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Own Profile</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Products</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-products-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_products" {{ old('access_products') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-products-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_products" {{ old('show_products') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-products-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_products" {{ old('create_products') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-products-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_products" {{ old('edit_products') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-products-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_products" {{ old('delete_products') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-products-5" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_product_categories" {{ old('access_product_categories') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Category</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-products-6" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="print_barcodes" {{ old('print_barcodes') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Print Barcodes</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Adjustments</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-adjustments-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_adjustments" {{ old('access_adjustments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-adjustments-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_adjustments" {{ old('create_adjustments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-adjustments-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_adjustments" {{ old('show_adjustments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-adjustments-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_adjustments" {{ old('edit_adjustments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-adjustments-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_adjustments" {{ old('delete_adjustments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Quotations</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-quotations-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_quotations" {{ old('access_quotations') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-quotations-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_quotations" {{ old('create_quotations') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-quotations-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_quotations" {{ old('show_quotations') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-quotations-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_quotations" {{ old('edit_quotations') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-quotations-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_quotations" {{ old('delete_quotations') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-quotations-5" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="send_quotation_mails" {{ old('send_quotation_mails') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Send Email</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-quotations-6" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_quotation_sales" {{ old('create_quotation_sales') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Sale From Quotation</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Expenses</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-expenses-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_expenses" {{ old('access_expenses') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-expenses-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_expenses" {{ old('create_expenses') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-expenses-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_expenses" {{ old('edit_expenses') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-expenses-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_expenses" {{ old('delete_expenses') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-expenses-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_expense_categories" {{ old('access_expense_categories') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Category</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Customers</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-customers-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_customers" {{ old('access_customers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-customers-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_customers" {{ old('create_customers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-customers-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_customers" {{ old('show_customers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-customers-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_customers" {{ old('edit_customers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-customers-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_customers" {{ old('delete_customers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Suppliers</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-suppliers-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_suppliers" {{ old('access_suppliers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-suppliers-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_suppliers" {{ old('create_suppliers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-suppliers-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_suppliers" {{ old('show_suppliers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-suppliers-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_suppliers" {{ old('edit_suppliers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-suppliers-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_customers" {{ old('delete_customers') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Sales</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sales-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_sales" {{ old('access_sales') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sales-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_sales" {{ old('create_sales') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sales-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_suppliers" {{ old('show_sales') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sales-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_sales" {{ old('edit_sales') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sales-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_sales" {{ old('delete_sales') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sales-5" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_pos_sales" {{ old('create_pos_sales') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">POS System</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sales-6" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_sale_payments" {{ old('access_sale_payments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Payments</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Sale Returns</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sale-returns-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_sale_returns" {{ old('access_sale_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sale-returns-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_sale_returns" {{ old('create_sale_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sale-returns-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_sale_returns" {{ old('show_sale_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sale-returns-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_sale_returns" {{ old('edit_sale_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sale-returns-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_sale_returns" {{ old('delete_sale_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-sale-returns-5" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_sale_return_payments" {{ old('access_sale_return_payments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Payments</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Purchases</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchases-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_purchases" {{ old('access_purchases') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchases-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_purchases" {{ old('create_purchases') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchases-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_purchases" {{ old('show_purchases') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchases-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_purchases" {{ old('edit_purchases') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchases-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_purchases" {{ old('delete_purchases') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchases-5" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_purchase_payments" {{ old('access_purchase_payments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Payments</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Purchase Returns</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchase-returns-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_purchase_returns" {{ old('access_purchase_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchase-returns-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_purchase_returns" {{ old('create_purchase_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchase-returns-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="show_purchase_returns" {{ old('show_purchase_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">View</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchase-returns-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_purchase_returns" {{ old('edit_purchase_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchase-returns-4" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_purchase_returns" {{ old('delete_purchase_returns') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-purchase-returns-5" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_purchase_return_payments" {{ old('access_purchase_return_payments') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Payments</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Currencies</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-currencies-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_currencies" {{ old('access_currencies') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-currencies-1" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="create_currencies" {{ old('create_currencies') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Create</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-currencies-2" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="edit_currencies" {{ old('edit_currencies') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Edit</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-currencies-3" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="delete_currencies" {{ old('delete_currencies') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Delete</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Reports</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-reports-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_reports" {{ old('access_reports') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                    </div>
                </div>
                <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
                    <h3 class="mb-3 text-sm font-bold text-stone-900">Settings</h3>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50">
                            <input type="checkbox" id="perm-settings-0" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="access_settings" {{ old('access_settings') ? 'checked' : '' }}>
                            <span class="min-w-0 break-words">Access</span>
                        </label>
                    </div>
                </div>
            </div>
        </x-ui.card>

        <div class="admin-sticky-actions">
            <a href="{{ route('roles.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-ui.icon name="check" class="h-4 w-4" /> Create Role</button>
        </div>
    </form>
@endsection

@push('page_scripts')
    <script>
        (function () {
            var selectAll = document.getElementById('select-all');
            var checks = Array.from(document.querySelectorAll('.perm-check'));
            var search = document.getElementById('permission-search');
            var syncAll = function () {
                if (!selectAll) return;
                selectAll.checked = checks.length > 0 && checks.every(function (c) { return c.checked; });
                selectAll.indeterminate = !selectAll.checked && checks.some(function (c) { return c.checked; });
            };
            selectAll && selectAll.addEventListener('change', function () {
                checks.forEach(function (c) { c.checked = selectAll.checked; });
                syncAll();
            });
            checks.forEach(function (c) { c.addEventListener('change', syncAll); });
            syncAll();
            search && search.addEventListener('input', function () {
                var term = search.value.trim().toLowerCase();
                document.querySelectorAll('[data-permission-group]').forEach(function (group) {
                    var visible = 0;
                    group.querySelectorAll('label').forEach(function (label) {
                        var match = !term || label.textContent.toLowerCase().indexOf(term) !== -1;
                        label.classList.toggle('hidden', !match);
                        if (match) visible++;
                    });
                    group.classList.toggle('hidden', visible === 0);
                });
            });
        })();
    </script>
@endpush
