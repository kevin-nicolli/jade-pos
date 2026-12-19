@props([
    'id' => 'admin-drawer',
    'title' => null,
    'subtitle' => null,
    'open' => false,
    'closeHref' => null,
    'maxWidth' => 'sm:max-w-lg',
])
@php
    $titleId = $id.'-title';
@endphp
<div id="{{ $id }}" data-drawer-root @if(!$open) hidden @endif
     @if($closeHref) data-drawer-dismiss-url="{{ $closeHref }}" @endif
     class="fixed inset-0 z-[90] {{ $open ? 'is-open' : '' }}"
     {{ $attributes->only('class') }}>
    <div data-drawer-backdrop class="absolute inset-0 bg-stone-900/45 opacity-0 backdrop-blur-[2px] transition-opacity duration-200"></div>
    <aside data-drawer-panel role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}"
           class="absolute inset-x-0 bottom-0 flex max-h-[92dvh] w-full translate-y-full flex-col rounded-t-2xl bg-white shadow-2xl transition-transform duration-200 sm:inset-y-0 sm:left-auto sm:right-0 sm:h-full sm:max-h-none {{ $maxWidth }} sm:translate-x-full sm:translate-y-0 sm:rounded-none sm:rounded-l-2xl">
        <div class="flex shrink-0 items-start justify-between gap-3 border-b border-stone-200 px-4 py-4 sm:px-5">
            <div class="min-w-0">
                <h2 id="{{ $titleId }}" class="text-base font-bold text-stone-900" data-drawer-title>{{ $title }}</h2>
                @if($subtitle)<p class="mt-0.5 text-xs text-stone-500" data-drawer-subtitle>{{ $subtitle }}</p>@endif
            </div>
            @if($closeHref)
                <a href="{{ $closeHref }}" class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-stone-500 hover:bg-stone-100 hover:text-stone-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Close panel" data-drawer-close>
                    <x-ui.icon name="x" class="h-5 w-5" />
                </a>
            @else
                <button type="button" class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-stone-500 hover:bg-stone-100 hover:text-stone-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Close panel" data-drawer-close>
                    <x-ui.icon name="x" class="h-5 w-5" />
                </button>
            @endif
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4 pb-[calc(1rem+env(safe-area-inset-bottom))] sm:px-5 sm:pb-5">
            {{ $slot }}
        </div>
    </aside>
</div>
