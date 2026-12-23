@extends('layouts.app')

@section('title', 'Catalog Import Review')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('products.index') }}">Products</a></li>
        <li class="breadcrumb-item active">Catalog Import Review</li>
    </ol>
@endsection

@section('content')
    @php
        $queryBase = array_filter($filters, fn ($value) => $value !== '');
        $urlWith = function (array $changes) use ($queryBase) {
            $query = array_filter(array_merge($queryBase, $changes), fn ($value) => $value !== '' && $value !== null);
            return route('admin.products.import-review.index', $query);
        };
        $activeStatus = $filters['status'] === '' ? 'active' : $filters['status'];
        $hasFilters = $filters['category'] !== '' || $filters['brand'] !== '' || $filters['search'] !== '' || $filters['status'] !== '';
    @endphp

    <div x-data="catalogImportReview(@js($clientConfig))" class="space-y-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-lg font-bold tracking-tight text-stone-900 sm:text-xl lg:hidden">Catalog Import Review</h2>
                <p class="mt-0.5 text-xs text-stone-500">Pick exact items to import. Nothing is inserted until you press Import Selected.</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold">
                <span class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-amber-800">Pending {{ $counts['pending'] }}</span>
                <span class="inline-flex items-center rounded-full border border-stone-200 bg-stone-100 px-2.5 py-1 text-stone-700">Already in DB {{ $counts['already_exists'] }}</span>
                <span class="inline-flex items-center rounded-full border border-stone-200 bg-white px-2.5 py-1 text-stone-500">Ignored {{ $counts['ignored'] }}</span>
            </div>
        </div>

        <div class="rounded-2xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4">
            <form method="POST" action="{{ route('admin.products.import-review.url') }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                @csrf
                <label class="min-w-0 flex-1">
                    <span class="block text-xs font-semibold text-stone-700">Import products from a URL</span>
                    <span class="mt-0.5 block text-[11px] text-stone-500">Paste a product page link, or a category or product list link. Set the item limit to control how many products a list page stages.</span>
                    <input type="url" name="url" value="{{ old('url') }}" required maxlength="2048" inputmode="url" autocomplete="url" placeholder="https://example.com/product/item or https://example.com/category/list" class="mt-1.5 min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </label>
                <label class="w-full shrink-0 sm:w-28">
                    <span class="block text-xs font-semibold text-stone-700">Item limit</span>
                    <span class="mt-0.5 block text-[11px] text-stone-500">1 to 100</span>
                    <input type="number" name="limit" value="{{ old('limit', $maxListItems) }}" min="1" max="100" step="1" inputmode="numeric" required class="mt-1.5 min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </label>
                <button type="submit" class="inline-flex min-h-[48px] shrink-0 items-center justify-center rounded-xl border border-stone-900 bg-stone-900 px-4 text-xs font-semibold text-white shadow-sm hover:bg-stone-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Scrape URL</button>
            </form>
            @error('url')
                <p class="mt-2 text-xs font-medium text-red-700" role="alert">{{ $message }}</p>
            @enderror
            @error('limit')
                <p class="mt-2 text-xs font-medium text-red-700" role="alert">{{ $message }}</p>
            @enderror
        </div>

        @if(is_array($summary))
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900" role="status">
                <p class="font-semibold">
                    Last import: {{ $summary['imported'] }} inserted, {{ $summary['skipped_existing'] }} skipped already in DB.
                    @if(($summary['skipped_ignored'] ?? 0) > 0)
                        {{ $summary['skipped_ignored'] }} skipped ignored.
                    @endif
                    @if(($summary['skipped_missing'] ?? 0) > 0)
                        {{ $summary['skipped_missing'] }} missing.
                    @endif
                    @if(($summary['images'] ?? 0) > 0)
                        {{ $summary['images'] }} image{{ $summary['images'] === 1 ? '' : 's' }} saved.
                    @endif
                </p>
            </div>
        @endif

        @if(!$stagingExists)
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                <p class="font-semibold">No staging items yet.</p>
                <p class="mt-1 break-all text-xs">Paste a product or list page URL above to scrape items, or place <code>suysing_staging.json</code> at <code>{{ $stagingPath }}</code>, then reload this page.</p>
            </div>
        @elseif($stagingError)
            <div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <p class="font-semibold">Cannot read the staging file.</p>
                <p class="mt-1 text-xs">{{ $stagingError }}</p>
            </div>
        @else
            <div class="rounded-2xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4">
                <form method="GET" action="{{ route('admin.products.import-review.index') }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    @if($filters['category'] !== '')
                        <input type="hidden" name="category" value="{{ $filters['category'] }}">
                    @endif
                    @if($filters['status'] !== '')
                        <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    @endif
                    <label class="relative min-w-0 flex-1">
                        <span class="sr-only">Search staging items</span>
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-stone-400"><x-ui.icon name="search" class="h-4 w-4" /></span>
                        <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search SKU, barcode, name…" autocomplete="off" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white pl-9 pr-3 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                    </label>
                    <div class="flex min-w-0 gap-2">
                        <label class="min-w-0 flex-1 sm:w-48 sm:flex-none">
                            <span class="sr-only">Filter by brand</span>
                            <select name="brand" onchange="this.form.submit()" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white px-2.5 text-xs font-medium text-stone-700 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                <option value="">All brands</option>
                                @foreach($brands as $brand)
                                    <option value="{{ $brand }}" @selected(mb_strtolower($filters['brand']) === mb_strtolower($brand))>{{ $brand }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="inline-flex min-h-[48px] shrink-0 items-center justify-center rounded-xl border border-stone-900 bg-stone-900 px-4 text-xs font-semibold text-white shadow-sm hover:bg-stone-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Search</button>
                    </div>
                </form>

                @if($hasFilters)
                    <div class="mt-2 flex justify-end">
                        <a href="{{ route('admin.products.import-review.index') }}" class="text-xs font-semibold text-emerald-700 hover:text-emerald-800">Clear filters</a>
                    </div>
                @endif

                <div class="mt-3 flex gap-2 overflow-x-auto pb-1" aria-label="Category filters">
                    <a href="{{ $urlWith(['category' => '']) }}" @class([
                        'inline-flex min-h-[40px] shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-3 text-xs font-semibold',
                        'border-emerald-600 bg-emerald-600 text-white' => $filters['category'] === '',
                        'border-stone-200 bg-white text-stone-600 hover:bg-stone-50' => $filters['category'] !== '',
                    ])>All categories <span class="text-[10px] opacity-80">{{ array_sum($categoryCounts) }}</span></a>
                    @foreach($categoryCounts as $categoryName => $categoryCount)
                        <a href="{{ $urlWith(['category' => $filters['category'] === $categoryName ? '' : $categoryName]) }}" @class([
                            'inline-flex min-h-[40px] shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-3 text-xs font-semibold',
                            'border-emerald-600 bg-emerald-600 text-white' => mb_strtolower($filters['category']) === mb_strtolower($categoryName),
                            'border-stone-200 bg-white text-stone-600 hover:bg-stone-50' => mb_strtolower($filters['category']) !== mb_strtolower($categoryName),
                        ])>{{ $categoryName }} <span class="text-[10px] opacity-80">{{ $categoryCount }}</span></a>
                    @endforeach
                </div>

                <div class="mt-2 flex gap-2 overflow-x-auto pb-1" aria-label="Status filters">
                    <a href="{{ $urlWith(['status' => '']) }}" @class([
                        'inline-flex min-h-[40px] shrink-0 items-center whitespace-nowrap rounded-full border px-3 text-xs font-semibold',
                        'border-stone-900 bg-stone-900 text-white' => $activeStatus === 'active',
                        'border-stone-200 bg-white text-stone-600 hover:bg-stone-50' => $activeStatus !== 'active',
                    ])>Active</a>
                    <a href="{{ $urlWith(['status' => 'pending']) }}" @class([
                        'inline-flex min-h-[40px] shrink-0 items-center whitespace-nowrap rounded-full border px-3 text-xs font-semibold',
                        'border-amber-500 bg-amber-500 text-stone-950' => $activeStatus === 'pending',
                        'border-stone-200 bg-white text-stone-600 hover:bg-stone-50' => $activeStatus !== 'pending',
                    ])>Pending</a>
                    <a href="{{ $urlWith(['status' => 'already_exists']) }}" @class([
                        'inline-flex min-h-[40px] shrink-0 items-center whitespace-nowrap rounded-full border px-3 text-xs font-semibold',
                        'border-stone-700 bg-stone-700 text-white' => $activeStatus === 'already_exists',
                        'border-stone-200 bg-white text-stone-600 hover:bg-stone-50' => $activeStatus !== 'already_exists',
                    ])>Already in DB</a>
                    <a href="{{ $urlWith(['status' => 'ignored']) }}" @class([
                        'inline-flex min-h-[40px] shrink-0 items-center whitespace-nowrap rounded-full border px-3 text-xs font-semibold',
                        'border-stone-500 bg-stone-500 text-white' => $activeStatus === 'ignored',
                        'border-stone-200 bg-white text-stone-600 hover:bg-stone-50' => $activeStatus !== 'ignored',
                    ])>Ignored</a>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs text-stone-500 tabular-nums">
                    Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" x-on:click="selectAllVisible()" class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-stone-300 bg-white px-3 text-xs font-semibold text-stone-700 shadow-sm hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Select All Visible</button>
                    <button type="button" x-on:click="deselectAll()" class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-stone-300 bg-white px-3 text-xs font-semibold text-stone-700 shadow-sm hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Deselect All</button>
                </div>
            </div>

            @forelse($items as $item)
                @php
                    $isPending = $item['status'] === 'pending';
                    $needsPrice = $item['retail_price'] === null || (float) $item['retail_price'] <= 0;
                    $displayCategory = $item['category'] !== '' ? $item['category'] : 'Uncategorized';
                @endphp
                <article x-data="{ sku: @js($item['source_sku']) }" class="rounded-2xl border bg-white p-3 shadow-sm transition sm:p-4" :class="isSelected(sku) ? 'border-emerald-400 ring-1 ring-emerald-200' : 'border-stone-200'">
                    <div class="flex items-start gap-2.5 sm:gap-3">
                        <label @class([
                            'inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border',
                            'border-stone-200 bg-stone-50 hover:bg-emerald-50 cursor-pointer' => $isPending,
                            'border-stone-200 bg-stone-100 opacity-60 cursor-not-allowed' => !$isPending,
                        ])>
                            <input type="checkbox" class="h-6 w-6 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500 disabled:cursor-not-allowed" :checked="isSelected(sku)" x-on:change="toggle(sku, $event.target.checked)" @disabled(!$item['selectable']) aria-label="Select {{ $item['name'] }}">
                        </label>

                        <div class="relative h-16 w-16 shrink-0 overflow-hidden rounded-xl border border-stone-200 bg-stone-100 sm:h-20 sm:w-20">
                            <div class="absolute inset-0 grid place-items-center text-stone-400"><x-ui.icon name="package" class="h-6 w-6" /></div>
                            @if($item['image_url'] !== '')
                                <img src="{{ $item['image_url'] }}" alt="" loading="lazy" class="relative h-full w-full object-cover" onerror="this.style.display='none'">
                            @endif
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="break-words text-sm font-bold leading-5 text-stone-900">{{ $item['name'] }}</h3>
                                    <p class="mt-0.5 break-all text-[11px] text-stone-500">SKU {{ $item['source_sku'] }}@if($item['barcode'] !== '') · {{ $item['barcode'] }}@endif</p>
                                    @if(($item['source_url'] ?? '') !== '')
                                        <a href="{{ $item['source_url'] }}" target="_blank" rel="noopener noreferrer" class="mt-0.5 block truncate text-[11px] font-medium text-emerald-700 hover:text-emerald-800">View source page</a>
                                    @endif
                                </div>
                                <div class="flex shrink-0 flex-wrap justify-end gap-1">
                                    @if($item['status'] === 'already_exists')
                                        <span class="inline-flex items-center rounded-full border border-stone-200 bg-stone-100 px-2 py-0.5 text-[10px] font-semibold text-stone-700">Already in DB</span>
                                    @elseif($item['status'] === 'ignored')
                                        <span class="inline-flex items-center rounded-full border border-stone-200 bg-stone-50 px-2 py-0.5 text-[10px] font-semibold text-stone-500">Ignored</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Pending</span>
                                        @if($needsPrice)
                                            <span class="inline-flex items-center rounded-full border border-red-200 bg-red-50 px-2 py-0.5 text-[10px] font-semibold text-red-700">Price TBD</span>
                                        @endif
                                    @endif
                                </div>
                            </div>

                            <dl class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-stone-600">
                                <div><dt class="inline text-stone-400">Brand:</dt> <dd class="inline">{{ $item['brand'] !== '' ? $item['brand'] : '—' }}</dd></div>
                                                                    <div><dt class="inline text-stone-400">Category:</dt> <dd class="inline">{{ $displayCategory }}</dd></div>
                                @if(($item['description'] ?? '') !== '')
                                    <div class="w-full"><dt class="inline text-stone-400">Description:</dt> <dd class="inline">{{ \Illuminate\Support\Str::limit($item['description'], 180) }}</dd></div>
                                @endif
                                <div>
                                    <dt class="inline text-stone-400">Pack:</dt>
                                    <dd class="inline">
                                        @if($item['pack_info'] !== '')
                                            {{ $item['pack_info'] }}
                                            @if($item['pack']['size'] !== null)
                                                <span class="text-stone-400">({{ $item['pack']['case_qty'] ?? $item['case_qty'] ?? '?' }} pcs, {{ $item['pack']['size'] }} each)</span>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </dd>
                                </div>
                            </dl>

                            @if($isPending)
                                <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
                                    <label class="block min-w-0">
                                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-stone-500">Retail price</span>
                                        <input type="number" min="0" step="0.01" inputmode="decimal" placeholder="{{ $item['retail_price'] !== null ? number_format((float) $item['retail_price'], 2, '.', '') : '0.00' }}" :value="overrideValue(sku, 'retail_price')" x-on:input="setOverride(sku, 'retail_price', $event.target.value)" class="mt-1 min-h-[44px] w-full min-w-0 rounded-xl border border-stone-300 bg-white px-2.5 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                    </label>
                                    <label class="block min-w-0">
                                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-stone-500">Wholesale</span>
                                        <input type="number" min="0" step="0.01" inputmode="decimal" placeholder="{{ $item['wholesale_price'] !== null ? number_format((float) $item['wholesale_price'], 2, '.', '') : 'Optional' }}" :value="overrideValue(sku, 'wholesale_price')" x-on:input="setOverride(sku, 'wholesale_price', $event.target.value)" class="mt-1 min-h-[44px] w-full min-w-0 rounded-xl border border-stone-300 bg-white px-2.5 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                    </label>
                                    <label class="col-span-2 block min-w-0 sm:col-span-1">
                                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-stone-500">Case qty</span>
                                        <input type="number" min="1" step="1" inputmode="numeric" placeholder="{{ $item['case_qty'] ?? 'Optional' }}" :value="overrideValue(sku, 'case_qty')" x-on:input="setOverride(sku, 'case_qty', $event.target.value)" class="mt-1 min-h-[44px] w-full min-w-0 rounded-xl border border-stone-300 bg-white px-2.5 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                    </label>
                                </div>
                            @elseif($item['status'] === 'already_exists')
                                <p class="mt-2 rounded-xl bg-stone-50 px-3 py-2 text-[11px] text-stone-500">Already in DB. This item is locked. Its stock and prices stay unchanged.</p>
                            @else
                                <p class="mt-2 rounded-xl bg-stone-50 px-3 py-2 text-[11px] text-stone-500">Ignored. Import it later by marking it pending in the staging file.</p>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-stone-300 bg-white p-6 text-center">
                    <p class="text-sm font-semibold text-stone-700">No items match these filters.</p>
                    <p class="mt-1 text-xs text-stone-500">Change the category, brand, status, or search text.</p>
                </div>
            @endforelse

            @if($paginator->hasPages())
                <nav class="flex items-center justify-between gap-2 pt-1" aria-label="Catalog review pages">
                    @if($paginator->onFirstPage())
                        <span class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-stone-200 bg-white px-4 text-xs font-semibold text-stone-300">Previous</span>
                    @else
                        <a href="{{ $paginator->previousPageUrl() }}" class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-xs font-semibold text-stone-700 shadow-sm hover:bg-stone-50">Previous</a>
                    @endif
                    <span class="text-xs font-medium text-stone-500 tabular-nums">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
                    @if($paginator->hasMorePages())
                        <a href="{{ $paginator->nextPageUrl() }}" class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-xs font-semibold text-stone-700 shadow-sm hover:bg-stone-50">Next</a>
                    @else
                        <span class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-stone-200 bg-white px-4 text-xs font-semibold text-stone-300">Next</span>
                    @endif
                </nav>
            @endif
        @endif

        <form x-ref="importForm" method="POST" :action="formAction" class="sticky bottom-0 z-30 -mx-3 mt-4 border-t border-stone-200 bg-white/95 px-3 py-3 shadow-[0_-4px_16px_rgba(0,0,0,0.08)] backdrop-blur sm:mx-0 sm:rounded-2xl sm:border sm:px-4" style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom));" x-on:submit.prevent>
            @csrf
            <template x-for="selectedSku in selectedList" :key="'selected-' + selectedSku">
                <input type="hidden" name="selected[]" :value="selectedSku">
            </template>
            <template x-for="selectedSku in selectedList" :key="'overrides-' + selectedSku">
                <span class="hidden">
                    <input type="hidden" :name="`overrides[${selectedSku}][retail_price]`" :value="overrideValue(selectedSku, 'retail_price')">
                    <input type="hidden" :name="`overrides[${selectedSku}][wholesale_price]`" :value="overrideValue(selectedSku, 'wholesale_price')">
                    <input type="hidden" :name="`overrides[${selectedSku}][case_qty]`" :value="overrideValue(selectedSku, 'case_qty')">
                </span>
            </template>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-sm font-semibold text-stone-800"><span x-text="selectedCount"></span> selected</div>
                <div class="flex min-w-0 flex-1 flex-wrap items-center justify-end gap-2">
                    <button type="button" x-on:click="submitWith(config.ignoreUrl, 'ignore')" :disabled="selectedCount === 0 || submitting" class="inline-flex min-h-[48px] flex-1 items-center justify-center gap-1.5 rounded-xl border border-stone-300 bg-white px-3 text-xs font-semibold text-stone-700 shadow-sm hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:cursor-not-allowed disabled:opacity-50 sm:flex-none">
                        <svg x-show="submitting && action === 'ignore'" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
                        <span x-text="submitting && action === 'ignore' ? 'Ignoring…' : 'Ignore Selected'"></span>
                    </button>
                    <button type="button" x-on:click="submitWith(config.importUrl, 'import')" :disabled="selectedCount === 0 || submitting" class="inline-flex min-h-[48px] flex-1 items-center justify-center gap-2 rounded-xl border border-emerald-600 bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 sm:flex-none">
                        <svg x-show="submitting && action === 'import'" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
                        <span x-text="submitting && action === 'import' ? 'Importing…' : `Import Selected (${selectedCount})`"></span>
                    </button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('page_scripts')
    <script>
        window.catalogImportReview = function (config) {
            return {
                config: config,
                selected: {},
                overrides: {},
                submitting: false,
                action: null,
                formAction: config.importUrl,
                storageKey: 'jade.catalogImportReview.selection',
                visibleSkus: config.items.filter((item) => !item.blocked).map((item) => item.sku),

                init() {
                    try {
                        if (config.resetSelection) {
                            sessionStorage.removeItem(this.storageKey);
                        } else {
                            const raw = sessionStorage.getItem(this.storageKey);
                            const saved = raw ? JSON.parse(raw) : null;
                            if (saved && saved.selected) this.selected = saved.selected;
                            if (saved && saved.overrides) this.overrides = saved.overrides;
                        }
                    } catch (e) {
                        this.selected = {};
                        this.overrides = {};
                    }

                    config.items.forEach((item) => {
                        if (item.blocked) {
                            delete this.selected[item.sku];
                            delete this.overrides[item.sku];
                        }
                    });
                    this.persist();
                },

                get selectedList() {
                    return Object.keys(this.selected).filter((sku) => this.selected[sku]);
                },

                get selectedCount() {
                    return this.selectedList.length;
                },

                isSelected(sku) {
                    return !!this.selected[sku];
                },

                toggle(sku, checked) {
                    const next = { ...this.selected };
                    if (checked) {
                        next[sku] = true;
                    } else {
                        delete next[sku];
                        const nextOverrides = { ...this.overrides };
                        delete nextOverrides[sku];
                        this.overrides = nextOverrides;
                    }
                    this.selected = next;
                    this.persist();
                },

                overrideValue(sku, field) {
                    return (this.overrides[sku] && this.overrides[sku][field]) || '';
                },

                setOverride(sku, field, value) {
                    this.overrides = {
                        ...this.overrides,
                        [sku]: { ...(this.overrides[sku] || {}), [field]: value },
                    };
                    this.persist();
                },

                selectAllVisible() {
                    const next = { ...this.selected };
                    this.visibleSkus.forEach((sku) => { next[sku] = true; });
                    this.selected = next;
                    this.persist();
                },

                deselectAll() {
                    this.selected = {};
                    this.overrides = {};
                    this.persist();
                },

                submitWith(url, type) {
                    if (!this.selectedCount || this.submitting) return;
                    this.action = type;
                    this.formAction = url;
                    this.submitting = true;
                    this.$nextTick(() => this.$refs.importForm.submit());
                },

                persist() {
                    try {
                        sessionStorage.setItem(this.storageKey, JSON.stringify({
                            selected: this.selected,
                            overrides: this.overrides,
                        }));
                    } catch (e) {
                        // Ignore storage quota or privacy mode errors.
                    }
                },
            };
        };
    </script>
@endpush
