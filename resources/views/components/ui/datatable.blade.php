@props([
    'dataTable',
    'addRoute' => null,
    'addLabel' => 'Add',
    'addModalTarget' => null,
    'addDrawerTarget' => null,
    'tableId' => null,
])
@php
    $tableId = $tableId ?: 'admin-table-'.uniqid();
    $filterTitleId = $tableId.'-filter-title';
@endphp
<div class="admin-datatable-shell relative space-y-3" data-admin-table data-table-id="{{ $tableId }}" data-testid="datatable-shell">
    <div class="admin-loading-bar" aria-hidden="true"></div>

    <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
            <label class="relative min-w-0 flex-1 basis-full sm:basis-64 lg:max-w-xs">
                <span class="sr-only">Search records</span>
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-stone-400"><x-ui.icon name="search" class="h-4 w-4" /></span>
                <input type="search" data-table-search placeholder="Search records…" autocomplete="off" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white pl-9 pr-3 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
            </label>

            <button type="button" data-table-filter-open class="inline-flex min-h-[48px] items-center gap-2 rounded-xl border border-stone-300 bg-white px-3 text-xs font-semibold text-stone-700 shadow-sm hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Open filters">
                <x-ui.icon name="filter" class="h-4 w-4" /> Filters
                <span data-filter-count class="hidden min-w-[18px] rounded-full bg-emerald-600 px-1.5 py-0.5 text-center text-[10px] font-bold leading-none text-white"></span>
            </button>

            <div class="flex items-center gap-1.5">
                <label class="sr-only" for="{{ $tableId }}-sort">Sort by</label>
                <select id="{{ $tableId }}-sort" data-table-sort-col class="min-h-[48px] w-[130px] rounded-xl border border-stone-300 bg-white px-2.5 text-xs font-medium text-stone-700 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                    <option value="">Sort: default</option>
                </select>
                <button type="button" data-table-sort-dir class="inline-flex h-12 w-12 items-center justify-center rounded-xl border border-stone-300 bg-white text-sm font-bold text-stone-700 shadow-sm hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Sort ascending" title="Toggle sort direction">↑</button>
            </div>

            <label class="sr-only" for="{{ $tableId }}-length">Rows per page</label>
            <select id="{{ $tableId }}-length" data-table-length class="min-h-[48px] rounded-xl border border-stone-300 bg-white px-2.5 text-xs font-medium text-stone-700 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                <option value="10">10 / page</option>
                <option value="25">25 / page</option>
                <option value="50">50 / page</option>
                <option value="100">100 / page</option>
            </select>
        </div>

        @if($addRoute)
            <a href="{{ $addRoute }}" class="inline-flex min-h-[48px] shrink-0 items-center justify-center gap-2 rounded-xl border border-emerald-600 bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2" data-testid="table-add">
                <x-ui.icon name="plus" class="h-4 w-4" /> {{ $addLabel }}
            </a>
        @elseif($addDrawerTarget)
            <button type="button" data-toggle="drawer" data-target="{{ $addDrawerTarget }}" class="inline-flex min-h-[48px] shrink-0 items-center justify-center gap-2 rounded-xl border border-emerald-600 bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2" data-testid="table-add">
                <x-ui.icon name="plus" class="h-4 w-4" /> {{ $addLabel }}
            </button>
        @elseif($addModalTarget)
            <button type="button" data-toggle="modal" data-target="{{ $addModalTarget }}" class="inline-flex min-h-[48px] shrink-0 items-center justify-center gap-2 rounded-xl border border-emerald-600 bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2" data-testid="table-add">
                <x-ui.icon name="plus" class="h-4 w-4" /> {{ $addLabel }}
            </button>
        @endif
    </div>

    <div data-active-filters class="flex flex-wrap items-center gap-1.5 empty:hidden" aria-live="polite"></div>

    <div class="admin-table-desktop overflow-x-auto rounded-xl border border-stone-200">
        {!! $dataTable->table(['class' => 'admin-datatable w-full']) !!}
    </div>
    <div class="admin-mobile-list" data-mobile-list></div>

    <div class="flex flex-col gap-2 border-t border-stone-100 pt-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-stone-500 tabular-nums" data-table-info></p>
        <nav class="admin-table-pager flex flex-wrap items-center gap-1.5" data-table-pager aria-label="Table pagination"></nav>
    </div>

    {{-- Filter bottom sheet --}}
    <div class="admin-filter-backdrop" data-filter-backdrop>
        <div class="admin-filter-sheet" role="dialog" aria-modal="true" aria-labelledby="{{ $filterTitleId }}">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 id="{{ $filterTitleId }}" class="text-base font-bold text-stone-900">Filter records</h2>
                    <p class="mt-0.5 text-xs text-stone-500">Choose a column and enter a value to filter this list.</p>
                </div>
                <button type="button" data-filter-close class="inline-flex h-12 w-12 items-center justify-center rounded-xl text-stone-500 hover:bg-stone-100" aria-label="Close filters">
                    <x-ui.icon name="x" class="h-5 w-5" />
                </button>
            </div>
            <div class="mt-4 space-y-4">
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700" for="{{ $tableId }}-filter-column">Column</label>
                    <select id="{{ $tableId }}-filter-column" data-filter-column class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"></select>
                </div>
                <div class="space-y-1.5">
                    <label class="block text-sm font-semibold text-stone-700" for="{{ $tableId }}-filter-value">Contains</label>
                    <input id="{{ $tableId }}-filter-value" data-filter-value type="text" placeholder="Type a value…" autocomplete="off" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>
                <div class="grid grid-cols-2 gap-3 pt-1">
                    <button type="button" data-filter-clear class="inline-flex min-h-[48px] items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-sm font-semibold text-stone-700 hover:bg-stone-50">Clear all</button>
                    <button type="button" data-filter-apply class="inline-flex min-h-[48px] items-center justify-center rounded-xl border border-emerald-600 bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">Apply filter</button>
                </div>
            </div>
        </div>
    </div>
</div>
@once
    @push('datatable_styles')
        <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    @endpush
    @push('datatable_scripts')
        <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
        <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
        <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
        <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
        <script src="{{ asset('vendor/datatables/buttons.server-side.js') }}"></script>
    @endpush
@endonce
@push('page_scripts')
    {!! $dataTable->scripts() !!}
@endpush
