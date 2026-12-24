<div class="relative" data-product-search x-data x-on:focus-product-search.window="setTimeout(() => { if (!window.matchMedia || !window.matchMedia('(min-width: 768px)').matches) return; const active = document.activeElement; const typingElsewhere = active && active.id !== 'product-search' && (['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName) || active.isContentEditable); if (typingElsewhere) return; $root.querySelector('#product-search')?.focus({ preventScroll: true }); }, 120)">
    <div class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-stone-400">
            <i class="bi bi-search"></i>
        </span>
        <input wire:keydown.escape="resetQuery" id="product-search" data-autofocus wire:model.live.debounce.200ms="query"
               type="text" enterkeyhint="search" class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white pl-10 pr-10 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100"
               placeholder="Type product name or code..." autocomplete="off">
        @if(!empty($query))
            <button type="button" wire:click="resetQuery" class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-r-xl text-stone-500 hover:text-stone-800" aria-label="Clear product search">
                <x-ui.icon name="x" class="h-4 w-4" />
            </button>
        @endif
    </div>

    <div wire:loading class="absolute inset-x-0 top-full z-10 mt-2 rounded-2xl border border-stone-200 bg-white shadow-lg">
        <div class="flex justify-center p-4">
            <span class="inline-block h-5 w-5 animate-spin rounded-full border-2 border-emerald-200 border-t-emerald-600" role="status">
                <span class="sr-only">Loading...</span>
            </span>
        </div>
    </div>

    @if(!empty($query))
        <div wire:click="resetQuery" id="search-overlay" class="fixed inset-0 z-10"></div>
        @if($search_results->isNotEmpty())
            <div id="search-results" role="listbox" class="absolute inset-x-0 top-full z-20 mt-2 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-lg">
                <div class="max-h-[65dvh] overflow-y-auto">
                    @foreach($search_results as $result)
                        @php
                            $extraUnits = $result->productUnits->filter(fn ($pu) => !$pu->is_default && $pu->unit);
                        @endphp
                        <div class="border-b border-stone-100 p-2 last:border-b-0">
                            <button type="button" wire:click.prevent="selectProduct({{ $result }})"
                                    class="product-link flex min-h-[48px] w-full items-center justify-between gap-3 rounded-xl px-2.5 py-2 text-left text-sm text-stone-800 transition-colors hover:bg-stone-50 focus:bg-emerald-50 focus:outline-none"
                                    data-product-option role="option" aria-selected="false">
                                <span class="min-w-0">
                                    <span class="block truncate font-semibold">{{ $result->product_name }}</span>
                                    <span class="mt-0.5 block truncate text-xs text-stone-500">
                                        {{ $result->product_code }}
                                        @if($result->category) · {{ $result->category->category_name }} @endif
                                        · Stock: {{ $result->product_quantity }} {{ $result->product_unit }}
                                    </span>
                                </span>
                                <span class="shrink-0 text-right text-sm font-semibold text-emerald-700 tabular-nums">
                                    {{ format_currency($result->product_price) }}
                                    <span class="block text-[11px] font-medium text-stone-500">per {{ $result->product_unit }}</span>
                                </span>
                            </button>
                            @if($extraUnits->isNotEmpty())
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5 pl-2.5">
                                    <span class="text-[11px] font-semibold uppercase tracking-wide text-stone-400">Other units</span>
                                    @foreach($extraUnits as $pu)
                                        <button type="button" wire:click.prevent="selectProduct({{ $result }}, {{ $pu->unit_id }})"
                                                class="product-unit-link inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg border border-stone-200 bg-stone-50 px-2.5 text-xs font-semibold text-stone-700 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800">
                                            {{ $pu->unit->short_name }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                    @if($search_results->count() >= $how_many)
                        <div class="p-2 text-center">
                            <button type="button" wire:click="loadMore" class="btn btn-sm btn-secondary">
                                Load more <i class="bi bi-arrow-down-circle"></i>
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        @else
            <div id="search-not-found" class="absolute inset-x-0 top-full z-20 mt-2 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-medium text-amber-800 shadow-sm">
                No products found. Check the name or code.
            </div>
        @endif
    @endif
</div>
