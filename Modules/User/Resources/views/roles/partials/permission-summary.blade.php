@php
    $permissionGroups = \Modules\User\Support\PermissionCatalog::groups();
    $rolePermissions = $data->permissions->pluck('name')->map(fn ($name) => (string) $name)->all();
    $permissionSet = array_flip($rolePermissions);
    $selectedGroups = [];
    foreach ($permissionGroups as $group) {
        $labels = [];
        foreach ($group['items'] as $item) {
            if (isset($permissionSet[$item['value']])) {
                $labels[] = $item['label'];
            }
        }
        if ($labels !== []) {
            $selectedGroups[] = ['name' => $group['name'], 'labels' => $labels];
        }
    }
    $permissionCount = $data->permissions->count();
@endphp
<div class="flex w-full min-w-0 flex-col items-start gap-2 text-left">
    <span class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-800">
        {{ $permissionCount }} {{ $permissionCount === 1 ? 'permission' : 'permissions' }}
    </span>
    @if($permissionCount > 0)
        <details class="group w-full max-w-xl">
            <summary class="inline-flex min-h-[44px] cursor-pointer list-none items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-stone-600 hover:bg-stone-100 hover:text-stone-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 [&::-webkit-details-marker]:hidden">
                <span class="group-open:hidden">View permissions</span>
                <span class="hidden group-open:inline">Hide permissions</span>
                <span class="text-[10px] text-stone-400 transition group-open:rotate-180" aria-hidden="true">▾</span>
            </summary>
            <div class="mt-1 max-h-56 space-y-2.5 overflow-y-auto rounded-xl border border-stone-200 bg-stone-50 p-3 text-xs text-stone-600">
                @foreach($selectedGroups as $group)
                    <div>
                        <div class="font-semibold text-stone-800">{{ $group['name'] }}</div>
                        <div class="mt-0.5 leading-relaxed">{{ implode(', ', $group['labels']) }}</div>
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</div>
