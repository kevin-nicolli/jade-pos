@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'icon' => null,
])
@php
    $variants = [
        'primary' => 'bg-emerald-600 text-white border border-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500 shadow-sm',
        'secondary' => 'bg-white text-stone-700 border border-stone-300 hover:bg-stone-50 focus-visible:ring-stone-400',
        'outline' => 'bg-transparent text-emerald-700 border border-emerald-600 hover:bg-emerald-50 focus-visible:ring-emerald-500',
        'ghost' => 'bg-transparent text-stone-600 border border-transparent hover:bg-stone-100 hover:text-stone-900 focus-visible:ring-stone-400',
        'danger' => 'bg-red-600 text-white border border-red-600 hover:bg-red-700 focus-visible:ring-red-500 shadow-sm',
        'danger-soft' => 'bg-red-50 text-red-700 border border-red-200 hover:bg-red-100 focus-visible:ring-red-400',
        'warning' => 'bg-amber-500 text-stone-950 border border-amber-500 hover:bg-amber-400 focus-visible:ring-amber-500',
        'success' => 'bg-emerald-600 text-white border border-emerald-600 hover:bg-emerald-700 focus-visible:ring-emerald-500',
        'info' => 'bg-sky-600 text-white border border-sky-600 hover:bg-sky-700 focus-visible:ring-sky-500',
    ];
    $sizes = [
        'sm' => 'min-h-[48px] px-3 text-xs',
        'md' => 'min-h-[48px] px-4 text-sm',
        'lg' => 'min-h-[52px] px-5 text-base',
        'icon' => 'w-12 h-12 min-h-[48px] min-w-[48px] px-0 text-sm',
    ];
    $classes = 'inline-flex items-center justify-center gap-2 rounded-xl font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed '.($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
@endphp
@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if($icon)<x-ui.icon :name="$icon" class="w-4 h-4" />@endif{{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if($icon)<x-ui.icon :name="$icon" class="w-4 h-4" />@endif{{ $slot }}
    </button>
@endif
