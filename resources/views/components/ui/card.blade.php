@props(['padding' => 'p-4 sm:p-5', 'title' => null, 'subtitle' => null, 'header' => null, 'footer' => null])
<div {{ $attributes->merge(['class' => 'bg-white border border-stone-200 rounded-2xl shadow-sm']) }}>
    @if($header || isset($title))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 px-4 py-3.5 sm:px-5">
            <div class="min-w-0">
                @if(isset($title))
                    <h2 class="text-sm font-bold text-stone-900 sm:text-base">{{ $title }}</h2>
                @endif
                @if(isset($subtitle))
                    <p class="mt-0.5 text-xs text-stone-500">{{ $subtitle }}</p>
                @endif
                {{ $header ?? '' }}
            </div>
            @if(isset($actions))
                <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
            @endif
        </div>
    @endif
    <div class="{{ $padding }}">{{ $slot }}</div>
    @if($footer || isset($footerSlot))
        <div class="border-t border-stone-200 px-4 py-3 sm:px-5">{{ $footer ?? $footerSlot }}</div>
    @endif
</div>
