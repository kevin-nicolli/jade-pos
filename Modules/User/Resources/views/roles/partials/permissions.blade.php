@php
    $permissionGroups = \Modules\User\Support\PermissionCatalog::groups();
    $isEditRole = isset($role) && $role;
    $selectedPermissions = old('permissions', $isEditRole ? $role->permissions->pluck('name')->all() : []);
    $selectedPermissions = array_map('strval', (array) $selectedPermissions);
@endphp
<div class="mb-4 flex flex-col gap-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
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
        <p class="text-xs leading-relaxed text-stone-500">Search filters the list. Select-all and clear buttons affect visible permissions only.</p>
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
                <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                    <h3 class="text-sm font-bold text-stone-900">{{ $group['name'] }}</h3>
                    <span class="text-xs font-medium text-stone-500" data-group-count>0 selected</span>
                    <span class="hidden text-[11px] font-medium text-stone-400" data-group-match></span>
                </div>
                <div class="flex shrink-0 items-center gap-1">
                    <button type="button" class="min-h-[44px] rounded-lg px-2.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" data-group-select-all aria-label="Select all visible permissions in {{ $group['name'] }}">Select all</button>
                    <button type="button" class="min-h-[44px] rounded-lg px-2.5 text-xs font-semibold text-stone-600 hover:bg-stone-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-stone-400" data-group-clear aria-label="Clear visible permissions in {{ $group['name'] }}">Clear</button>
                </div>
            </div>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach($group['items'] as $item)
                    @php
                        $isChecked = in_array((string) $item['value'], $selectedPermissions, true);
                    @endphp
                    <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 rounded-xl border border-stone-200 px-3 py-2.5 text-sm leading-snug text-stone-700 transition hover:bg-stone-50" data-permission-label>
                        <input type="checkbox" id="{{ $item['id'] }}" class="perm-check h-5 w-5 shrink-0 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" name="permissions[]" value="{{ $item['value'] }}" @checked($isChecked)>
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
