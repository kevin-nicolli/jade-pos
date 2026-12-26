@php
    $navClass = fn (bool $active) => 'admin-nav-link'.($active ? ' is-active' : '');
    $groupClass = 'admin-nav-group-label px-3 pb-1.5 pt-4 text-[10px] font-bold uppercase tracking-[0.14em] text-stone-500 first:pt-1';
@endphp

<div class="space-y-0.5">
    <div class="{{ $groupClass }}">Overview</div>
    <a href="{{ route('home') }}" class="{{ $navClass(request()->routeIs('home')) }}" @if(request()->routeIs('home')) aria-current="page" @endif>
        <x-ui.icon name="home" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Launcher</span>
    </a>
    <a href="{{ route('inbox.index') }}" class="{{ $navClass(request()->routeIs('inbox.*')) }}" @if(request()->routeIs('inbox.*')) aria-current="page" @endif>
        <x-ui.icon name="inbox" class="admin-nav-icon h-[18px] w-[18px]" />
        <span class="admin-nav-label flex min-w-0 flex-1 items-center gap-2">
            <span class="truncate">Shared Inbox</span>
            <span class="ml-auto inline-flex min-w-[20px] items-center justify-center rounded-full bg-emerald-500/20 px-1.5 py-0.5 text-[10px] font-bold text-emerald-200 tabular-nums" data-inbox-pending-badge style="display:none">0</span>
        </span>
    </a>
    @can('access_dashboard')
        <a href="{{ route('dashboard') }}" class="{{ $navClass(request()->routeIs('dashboard')) }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
            <x-ui.icon name="dashboard" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Dashboard</span>
        </a>
    @endcan

    @can('access_products')
        <div class="{{ $groupClass }}">Catalog</div>
        <a href="{{ route('products.index') }}" class="{{ $navClass(request()->routeIs('products.*')) }}" @if(request()->routeIs('products.*')) aria-current="page" @endif>
            <x-ui.icon name="package" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Products</span>
        </a>
        <a href="{{ route('admin.products.import-review.index') }}" class="{{ $navClass(request()->routeIs('admin.products.import-review.*')) }}" @if(request()->routeIs('admin.products.import-review.*')) aria-current="page" @endif>
            <x-ui.icon name="download" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Catalog Import</span>
        </a>
        @can('access_product_categories')
            <a href="{{ route('product-categories.index') }}" class="{{ $navClass(request()->routeIs('product-categories.*')) }}" @if(request()->routeIs('product-categories.*')) aria-current="page" @endif>
                <x-ui.icon name="tags" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Categories</span>
            </a>
        @endcan
        @can('print_barcodes')
            <a href="{{ route('barcode.print') }}" class="{{ $navClass(request()->routeIs('barcode.print')) }}" @if(request()->routeIs('barcode.print')) aria-current="page" @endif>
                <x-ui.icon name="barcode" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Print Barcode</span>
            </a>
        @endcan
        @can('access_adjustments')
            <div class="{{ $groupClass }}">Inventory</div>
            <a href="{{ route('adjustments.index') }}" class="{{ $navClass(request()->routeIs('adjustments.*')) }}" @if(request()->routeIs('adjustments.*')) aria-current="page" @endif>
                <x-ui.icon name="clipboard" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Stock Adjustments</span>
            </a>
        @endcan
    @endcan

    @canany(['access_sales', 'access_sale_returns', 'access_quotations'])
        <div class="{{ $groupClass }}">Sales &amp; Returns</div>
        @can('access_sales')
            <a href="{{ route('sales.index') }}" class="{{ $navClass(request()->routeIs('sales.*') || request()->routeIs('sale-payments.*') || request()->routeIs('app.pos.held')) }}" @if(request()->routeIs('sales.*') || request()->routeIs('sale-payments.*')) aria-current="page" @endif>
                <x-ui.icon name="cart" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Sales</span>
            </a>
        @endcan
        @can('access_sale_returns')
            <a href="{{ route('sale-returns.index') }}" class="{{ $navClass(request()->routeIs('sale-returns.*') || request()->routeIs('sale-return-payments.*')) }}" @if(request()->routeIs('sale-returns.*') || request()->routeIs('sale-return-payments.*')) aria-current="page" @endif>
                <x-ui.icon name="return" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Sale Returns</span>
            </a>
        @endcan
        @can('access_quotations')
            <a href="{{ route('quotations.index') }}" class="{{ $navClass(request()->routeIs('quotations.*') || request()->routeIs('quotation-sales.*')) }}" @if(request()->routeIs('quotations.*') || request()->routeIs('quotation-sales.*')) aria-current="page" @endif>
                <x-ui.icon name="document" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Quotations</span>
            </a>
        @endcan
        @can('access_sales')
            <a href="{{ route('app.pos.held') }}" class="{{ $navClass(request()->routeIs('app.pos.held')) }}" @if(request()->routeIs('app.pos.held')) aria-current="page" @endif>
                <x-ui.icon name="inbox" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Held Sales</span>
            </a>
        @endcan
    @endcanany

    @canany(['access_purchases', 'access_purchase_returns'])
        <div class="{{ $groupClass }}">Purchases</div>
        @can('access_purchases')
            <a href="{{ route('purchases.index') }}" class="{{ $navClass(request()->routeIs('purchases.*') || request()->routeIs('purchase-payments.*')) }}" @if(request()->routeIs('purchases.*') || request()->routeIs('purchase-payments.*')) aria-current="page" @endif>
                <x-ui.icon name="truck" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Purchases</span>
            </a>
        @endcan
        @can('access_purchase_returns')
            <a href="{{ route('purchase-returns.index') }}" class="{{ $navClass(request()->routeIs('purchase-returns.*') || request()->routeIs('purchase-return-payments.*')) }}" @if(request()->routeIs('purchase-returns.*') || request()->routeIs('purchase-return-payments.*')) aria-current="page" @endif>
                <x-ui.icon name="return" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Purchase Returns</span>
            </a>
        @endcan
    @endcanany

    @canany(['access_customers', 'access_suppliers'])
        <div class="{{ $groupClass }}">People</div>
        @can('access_customers')
            <a href="{{ route('customers.index') }}" class="{{ $navClass(request()->routeIs('customers.*')) }}" @if(request()->routeIs('customers.*')) aria-current="page" @endif>
                <x-ui.icon name="users" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Customers</span>
            </a>
            <a href="{{ route('utang.index') }}" class="{{ $navClass(request()->routeIs('utang.*')) }}" @if(request()->routeIs('utang.*')) aria-current="page" @endif>
                <x-ui.icon name="coins" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Utang</span>
            </a>
        @endcan
        @can('access_suppliers')
            <a href="{{ route('suppliers.index') }}" class="{{ $navClass(request()->routeIs('suppliers.*')) }}" @if(request()->routeIs('suppliers.*')) aria-current="page" @endif>
                <x-ui.icon name="truck" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Suppliers</span>
            </a>
        @endcan
    @endcanany

    @canany(['access_expenses', 'access_expense_categories'])
        <div class="{{ $groupClass }}">Expenses</div>
        @can('access_expenses')
            <a href="{{ route('expenses.index') }}" class="{{ $navClass(request()->routeIs('expenses.*')) }}" @if(request()->routeIs('expenses.*')) aria-current="page" @endif>
                <x-ui.icon name="wallet" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Expenses</span>
            </a>
        @endcan
        @can('access_expense_categories')
            <a href="{{ route('expense-categories.index') }}" class="{{ $navClass(request()->routeIs('expense-categories.*')) }}" @if(request()->routeIs('expense-categories.*')) aria-current="page" @endif>
                <x-ui.icon name="tags" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Expense Categories</span>
            </a>
        @endcan
    @endcanany

    @can('access_reports')
        <div class="{{ $groupClass }}">Reports</div>
        <a href="{{ route('profit-loss-report.index') }}" class="{{ $navClass(request()->routeIs('profit-loss-report.*')) }}" @if(request()->routeIs('profit-loss-report.*')) aria-current="page" @endif>
            <x-ui.icon name="chart" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Profit / Loss</span>
        </a>
        <a href="{{ route('sales-report.index') }}" class="{{ $navClass(request()->routeIs('sales-report.*')) }}" @if(request()->routeIs('sales-report.*')) aria-current="page" @endif>
            <x-ui.icon name="chart" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Sales Report</span>
        </a>
        <a href="{{ route('purchases-report.index') }}" class="{{ $navClass(request()->routeIs('purchases-report.*')) }}" @if(request()->routeIs('purchases-report.*')) aria-current="page" @endif>
            <x-ui.icon name="chart" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Purchases Report</span>
        </a>
        <a href="{{ route('sales-return-report.index') }}" class="{{ $navClass(request()->routeIs('sales-return-report.*')) }}" @if(request()->routeIs('sales-return-report.*')) aria-current="page" @endif>
            <x-ui.icon name="chart" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Sales Return Report</span>
        </a>
        <a href="{{ route('purchases-return-report.index') }}" class="{{ $navClass(request()->routeIs('purchases-return-report.*')) }}" @if(request()->routeIs('purchases-return-report.*')) aria-current="page" @endif>
            <x-ui.icon name="chart" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Purchases Return Report</span>
        </a>
        <a href="{{ route('payments-report.index') }}" class="{{ $navClass(request()->routeIs('payments-report.*')) }}" @if(request()->routeIs('payments-report.*')) aria-current="page" @endif>
            <x-ui.icon name="coins" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Payments Report</span>
        </a>
        <a href="{{ route('audit-history.index') }}" class="{{ $navClass(request()->routeIs('audit-history.*')) }}" @if(request()->routeIs('audit-history.*')) aria-current="page" @endif>
            <x-ui.icon name="clipboard" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Audit History</span>
        </a>
    @endcan

    <div class="{{ $groupClass }}">System</div>
    @can('access_user_management')
        <a href="{{ route('users.index') }}" class="{{ $navClass(request()->routeIs('users.*')) }}" @if(request()->routeIs('users.*')) aria-current="page" @endif>
            <x-ui.icon name="user" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Users</span>
        </a>
        <a href="{{ route('roles.index') }}" class="{{ $navClass(request()->routeIs('roles.*')) }}" @if(request()->routeIs('roles.*')) aria-current="page" @endif>
            <x-ui.icon name="shield" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Roles &amp; Permissions</span>
        </a>
    @endcan
    @can('access_units')
        <a href="{{ route('units.index') }}" class="{{ $navClass(request()->routeIs('units.*')) }}" @if(request()->routeIs('units.*')) aria-current="page" @endif>
            <x-ui.icon name="ruler" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Units</span>
        </a>
    @endcan
    @can('access_currencies')
        <a href="{{ route('currencies.index') }}" class="{{ $navClass(request()->routeIs('currencies.*')) }}" @if(request()->routeIs('currencies.*')) aria-current="page" @endif>
            <x-ui.icon name="coins" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">Currencies</span>
        </a>
    @endcan
    @can('access_settings')
        <a href="{{ route('settings.index') }}" class="{{ $navClass(request()->routeIs('settings.*')) }}" @if(request()->routeIs('settings.*')) aria-current="page" @endif>
            <x-ui.icon name="settings" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">System Settings</span>
        </a>
    @endcan
    <a href="{{ route('profile.edit') }}" class="{{ $navClass(request()->routeIs('profile.*')) }}" @if(request()->routeIs('profile.*')) aria-current="page" @endif>
        <x-ui.icon name="user-circle" class="admin-nav-icon h-[18px] w-[18px]" /><span class="admin-nav-label truncate">My Profile</span>
    </a>
</div>
