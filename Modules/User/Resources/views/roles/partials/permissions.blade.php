@php
    $isEditRole = isset($role) && $role;
    $selectedPermissions = old('permissions', $isEditRole ? $role->permissions->pluck('name')->all() : []);
    $selectedPermissions = array_map('strval', (array) $selectedPermissions);
    $permissionGroups = [
        [
            'name' => 'Dashboard',
            'items' => [
                ['id' => 'perm-dashboard-0', 'value' => 'access_dashboard', 'label' => 'Access'],
                ['id' => 'perm-dashboard-1', 'value' => 'show_total_stats', 'label' => 'Total Stats'],
                ['id' => 'perm-dashboard-2', 'value' => 'show_notifications', 'label' => 'Notifications'],
                ['id' => 'perm-dashboard-3', 'value' => 'show_month_overview', 'label' => 'Week Overview', 'edit_value' => 'show_week_overview'],
                ['id' => 'perm-dashboard-4', 'value' => 'show_month_overview', 'label' => 'Month Overview'],
                ['id' => 'perm-dashboard-5', 'value' => 'show_weekly_sales_purchases', 'label' => 'Weekly Sales & Purchases'],
                ['id' => 'perm-dashboard-6', 'value' => 'show_monthly_cashflow', 'label' => 'Monthly Cashflow'],
                ['id' => 'perm-dashboard-7', 'value' => 'show_top_categories', 'label' => 'Top Categories'],
                ['id' => 'perm-dashboard-8', 'value' => 'show_top_products', 'label' => 'Top Products'],
            ],
        ],
        [
            'name' => 'User Mangement',
            'items' => [
                ['id' => 'perm-user-mangement-0', 'value' => 'access_user_management', 'label' => 'Access'],
                ['id' => 'perm-user-mangement-1', 'value' => 'edit_own_profile', 'label' => 'Own Profile'],
            ],
        ],
        [
            'name' => 'Products',
            'items' => [
                ['id' => 'perm-products-0', 'value' => 'access_products', 'label' => 'Access'],
                ['id' => 'perm-products-1', 'value' => 'show_products', 'label' => 'View'],
                ['id' => 'perm-products-2', 'value' => 'create_products', 'label' => 'Create'],
                ['id' => 'perm-products-3', 'value' => 'edit_products', 'label' => 'Edit'],
                ['id' => 'perm-products-4', 'value' => 'delete_products', 'label' => 'Delete'],
                ['id' => 'perm-products-5', 'value' => 'access_product_categories', 'label' => 'Category'],
                ['id' => 'perm-products-6', 'value' => 'print_barcodes', 'label' => 'Print Barcodes'],
            ],
        ],
        [
            'name' => 'Adjustments',
            'items' => [
                ['id' => 'perm-adjustments-0', 'value' => 'access_adjustments', 'label' => 'Access'],
                ['id' => 'perm-adjustments-1', 'value' => 'create_adjustments', 'label' => 'Create'],
                ['id' => 'perm-adjustments-2', 'value' => 'show_adjustments', 'label' => 'View'],
                ['id' => 'perm-adjustments-3', 'value' => 'edit_adjustments', 'label' => 'Edit'],
                ['id' => 'perm-adjustments-4', 'value' => 'delete_adjustments', 'label' => 'Delete'],
            ],
        ],
        [
            'name' => 'Quotations',
            'items' => [
                ['id' => 'perm-quotations-0', 'value' => 'access_quotations', 'label' => 'Access'],
                ['id' => 'perm-quotations-1', 'value' => 'create_quotations', 'label' => 'Create'],
                ['id' => 'perm-quotations-2', 'value' => 'show_quotations', 'label' => 'View'],
                ['id' => 'perm-quotations-3', 'value' => 'edit_quotations', 'label' => 'Edit'],
                ['id' => 'perm-quotations-4', 'value' => 'delete_quotations', 'label' => 'Delete'],
                ['id' => 'perm-quotations-5', 'value' => 'send_quotation_mails', 'label' => 'Send Email'],
                ['id' => 'perm-quotations-6', 'value' => 'create_quotation_sales', 'label' => 'Sale From Quotation'],
            ],
        ],
        [
            'name' => 'Expenses',
            'items' => [
                ['id' => 'perm-expenses-0', 'value' => 'access_expenses', 'label' => 'Access'],
                ['id' => 'perm-expenses-1', 'value' => 'create_expenses', 'label' => 'Create'],
                ['id' => 'perm-expenses-2', 'value' => 'edit_expenses', 'label' => 'Edit'],
                ['id' => 'perm-expenses-3', 'value' => 'delete_expenses', 'label' => 'Delete'],
                ['id' => 'perm-expenses-4', 'value' => 'access_expense_categories', 'label' => 'Category'],
            ],
        ],
        [
            'name' => 'Customers',
            'items' => [
                ['id' => 'perm-customers-0', 'value' => 'access_customers', 'label' => 'Access'],
                ['id' => 'perm-customers-1', 'value' => 'create_customers', 'label' => 'Create'],
                ['id' => 'perm-customers-2', 'value' => 'show_customers', 'label' => 'View'],
                ['id' => 'perm-customers-3', 'value' => 'edit_customers', 'label' => 'Edit'],
                ['id' => 'perm-customers-4', 'value' => 'delete_customers', 'label' => 'Delete'],
            ],
        ],
        [
            'name' => 'Suppliers',
            'items' => [
                ['id' => 'perm-suppliers-0', 'value' => 'access_suppliers', 'label' => 'Access'],
                ['id' => 'perm-suppliers-1', 'value' => 'create_suppliers', 'label' => 'Create'],
                ['id' => 'perm-suppliers-2', 'value' => 'show_suppliers', 'label' => 'View'],
                ['id' => 'perm-suppliers-3', 'value' => 'edit_suppliers', 'label' => 'Edit'],
                ['id' => 'perm-suppliers-4', 'value' => 'delete_customers', 'label' => 'Delete'],
            ],
        ],
        [
            'name' => 'Sales',
            'items' => [
                ['id' => 'perm-sales-0', 'value' => 'access_sales', 'label' => 'Access'],
                ['id' => 'perm-sales-1', 'value' => 'create_sales', 'label' => 'Create'],
                ['id' => 'perm-sales-2', 'value' => 'show_suppliers', 'label' => 'View'],
                ['id' => 'perm-sales-3', 'value' => 'edit_sales', 'label' => 'Edit'],
                ['id' => 'perm-sales-4', 'value' => 'delete_sales', 'label' => 'Delete'],
                ['id' => 'perm-sales-5', 'value' => 'create_pos_sales', 'label' => 'POS System'],
                ['id' => 'perm-sales-6', 'value' => 'access_sale_payments', 'label' => 'Payments'],
            ],
        ],
        [
            'name' => 'Sale Returns',
            'items' => [
                ['id' => 'perm-sale-returns-0', 'value' => 'access_sale_returns', 'label' => 'Access'],
                ['id' => 'perm-sale-returns-1', 'value' => 'create_sale_returns', 'label' => 'Create'],
                ['id' => 'perm-sale-returns-2', 'value' => 'show_sale_returns', 'label' => 'View'],
                ['id' => 'perm-sale-returns-3', 'value' => 'edit_sale_returns', 'label' => 'Edit'],
                ['id' => 'perm-sale-returns-4', 'value' => 'delete_sale_returns', 'label' => 'Delete'],
                ['id' => 'perm-sale-returns-5', 'value' => 'access_sale_return_payments', 'label' => 'Payments'],
            ],
        ],
        [
            'name' => 'Purchases',
            'items' => [
                ['id' => 'perm-purchases-0', 'value' => 'access_purchases', 'label' => 'Access'],
                ['id' => 'perm-purchases-1', 'value' => 'create_purchases', 'label' => 'Create'],
                ['id' => 'perm-purchases-2', 'value' => 'show_purchases', 'label' => 'View'],
                ['id' => 'perm-purchases-3', 'value' => 'edit_purchases', 'label' => 'Edit'],
                ['id' => 'perm-purchases-4', 'value' => 'delete_purchases', 'label' => 'Delete'],
                ['id' => 'perm-purchases-5', 'value' => 'access_purchase_payments', 'label' => 'Payments'],
            ],
        ],
        [
            'name' => 'Purchase Returns',
            'items' => [
                ['id' => 'perm-purchase-returns-0', 'value' => 'access_purchase_returns', 'label' => 'Access'],
                ['id' => 'perm-purchase-returns-1', 'value' => 'create_purchase_returns', 'label' => 'Create'],
                ['id' => 'perm-purchase-returns-2', 'value' => 'show_purchase_returns', 'label' => 'View'],
                ['id' => 'perm-purchase-returns-3', 'value' => 'edit_purchase_returns', 'label' => 'Edit'],
                ['id' => 'perm-purchase-returns-4', 'value' => 'delete_purchase_returns', 'label' => 'Delete'],
                ['id' => 'perm-purchase-returns-5', 'value' => 'access_purchase_return_payments', 'label' => 'Payments'],
            ],
        ],
        [
            'name' => 'Currencies',
            'items' => [
                ['id' => 'perm-currencies-0', 'value' => 'access_currencies', 'label' => 'Access'],
                ['id' => 'perm-currencies-1', 'value' => 'create_currencies', 'label' => 'Create'],
                ['id' => 'perm-currencies-2', 'value' => 'edit_currencies', 'label' => 'Edit'],
                ['id' => 'perm-currencies-3', 'value' => 'delete_currencies', 'label' => 'Delete'],
            ],
        ],
        [
            'name' => 'Reports',
            'items' => [
                ['id' => 'perm-reports-0', 'value' => 'access_reports', 'label' => 'Access'],
            ],
        ],
        [
            'name' => 'Settings',
            'items' => [
                ['id' => 'perm-settings-0', 'value' => 'access_settings', 'label' => 'Access'],
            ],
        ],
    ];
@endphp
<div class="mb-4 flex flex-col gap-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-semibold text-stone-800">
            <input type="checkbox" id="select-all" class="h-5 w-5 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500">
            Select all visible permissions
        </label>
        <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-stone-700">
            <input type="checkbox" id="show-selected-only" class="h-5 w-5 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500">
            Show selected only
        </label>
    </div>
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-stone-500">Search filters the list. Select-all and clear controls affect visible permissions only.</p>
        <div class="relative w-full sm:max-w-xs">
            <input type="search" id="permission-search" placeholder="Search permissions..." aria-label="Search permissions" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm placeholder:text-stone-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
        </div>
    </div>
</div>
@error('permissions')<p class="mb-3 text-xs font-medium text-red-600">{{ $message }}</p>@enderror
<div class="grid gap-4 lg:grid-cols-2" id="permissions-grid">
    @foreach($permissionGroups as $group)
        <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm" data-permission-group>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex min-w-0 flex-wrap items-center gap-2">
                    <h3 class="text-sm font-bold text-stone-900">{{ $group['name'] }}</h3>
                    <span class="text-xs font-medium text-stone-500" data-group-count>0 selected</span>
                    <span class="hidden text-[11px] font-medium text-stone-400" data-group-match></span>
                </div>
                <div class="flex shrink-0 items-center gap-3">
                    <button type="button" class="min-h-[36px] rounded-lg px-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50" data-group-select-all aria-label="Select all visible permissions in {{ $group['name'] }}">Select visible</button>
                    <button type="button" class="min-h-[36px] rounded-lg px-2 text-xs font-semibold text-stone-600 hover:bg-stone-100" data-group-clear aria-label="Clear visible permissions in {{ $group['name'] }}">Clear</button>
                </div>
            </div>
            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($group['items'] as $item)
                    @php
                        $itemValue = ($isEditRole && isset($item['edit_value'])) ? $item['edit_value'] : $item['value'];
                        $isChecked = in_array((string) $itemValue, $selectedPermissions, true);
                    @endphp
                    <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-50" data-permission-label>
                        <input type="checkbox" id="{{ $item['id'] }}" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="{{ $itemValue }}" @checked($isChecked)>
                        <span class="min-w-0 break-words">{{ $item['label'] }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
@push('page_scripts')
<script>
(function () {
    var form = document.querySelector('#permissions-grid') && document.querySelector('#permissions-grid').closest('form');
    if (!form) return;
    var checks = function () { return Array.from(form.querySelectorAll('.perm-check')); };
    var groups = Array.from(form.querySelectorAll('[data-permission-group]'));
    var selectAll = form.querySelector('#select-all');
    var showSelected = form.querySelector('#show-selected-only');
    var search = form.querySelector('#permission-search');
    var isHidden = function (label) { return label.classList.contains('hidden'); };
    var syncAll = function () {
        if (!selectAll) return;
        var visible = checks().filter(function (c) {
            var label = c.closest('[data-permission-label]');
            return label && !isHidden(label);
        });
        selectAll.disabled = visible.length === 0;
        selectAll.checked = visible.length > 0 && visible.every(function (c) { return c.checked; });
        selectAll.indeterminate = !selectAll.checked && visible.some(function (c) { return c.checked; });
    };
    var syncTotal = function () {
        var total = checks().filter(function (c) { return c.checked; }).length;
        document.querySelectorAll('[data-permission-selected-count]').forEach(function (el) { el.textContent = String(total); });
    };
    var applyFilters = function () {
        var term = (search && search.value ? search.value : '').trim().toLowerCase();
        var selectedOnly = Boolean(showSelected && showSelected.checked);
        groups.forEach(function (group) {
            var visibleCount = 0;
            var selectedCount = 0;
            var matchCount = 0;
            group.querySelectorAll('[data-permission-label]').forEach(function (label) {
                var cb = label.querySelector('.perm-check');
                var selected = Boolean(cb && cb.checked);
                if (selected) selectedCount += 1;
                var textMatch = !term || label.textContent.toLowerCase().indexOf(term) !== -1;
                var show = textMatch && (!selectedOnly || selected);
                label.classList.toggle('hidden', !show);
                if (show) visibleCount += 1;
                if (textMatch) matchCount += 1;
            });
            group.classList.toggle('hidden', visibleCount === 0);
            var countEl = group.querySelector('[data-group-count]');
            if (countEl) countEl.textContent = selectedCount + ' selected';
            var matchEl = group.querySelector('[data-group-match]');
            if (matchEl) {
                if (term) {
                    matchEl.textContent = matchCount + (matchCount === 1 ? ' match' : ' matches');
                    matchEl.classList.remove('hidden');
                } else {
                    matchEl.textContent = '';
                    matchEl.classList.add('hidden');
                }
            }
        });
        syncAll();
        syncTotal();
    };
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checks().forEach(function (c) {
                var label = c.closest('[data-permission-label]');
                if (label && !isHidden(label)) c.checked = selectAll.checked;
            });
            applyFilters();
        });
    }
    if (showSelected) showSelected.addEventListener('change', applyFilters);
    if (search) search.addEventListener('input', applyFilters);
    form.addEventListener('change', function (e) {
        if (e.target instanceof HTMLInputElement && e.target.classList.contains('perm-check')) applyFilters();
    });
    groups.forEach(function (group) {
        var selectGroup = group.querySelector('[data-group-select-all]');
        var clearGroup = group.querySelector('[data-group-clear]');
        if (selectGroup) {
            selectGroup.addEventListener('click', function () {
                group.querySelectorAll('[data-permission-label]').forEach(function (label) {
                    if (isHidden(label)) return;
                    var cb = label.querySelector('.perm-check');
                    if (cb) cb.checked = true;
                });
                applyFilters();
            });
        }
        if (clearGroup) {
            clearGroup.addEventListener('click', function () {
                group.querySelectorAll('[data-permission-label]').forEach(function (label) {
                    if (isHidden(label)) return;
                    var cb = label.querySelector('.perm-check');
                    if (cb) cb.checked = false;
                });
                applyFilters();
            });
        }
    });
    applyFilters();
})();
</script>
@endpush
