@props(['variant' => 'stone', 'dot' => false])
@php
    $variants = [
        'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'green' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'amber' => 'bg-amber-50 text-amber-800 border-amber-200',
        'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
        'red' => 'bg-red-50 text-red-700 border-red-200',
        'danger' => 'bg-red-50 text-red-700 border-red-200',
        'sky' => 'bg-sky-50 text-sky-700 border-sky-200',
        'info' => 'bg-sky-50 text-sky-700 border-sky-200',
        'violet' => 'bg-violet-50 text-violet-700 border-violet-200',
        'stone' => 'bg-stone-100 text-stone-700 border-stone-200',
        'slate' => 'bg-stone-100 text-stone-700 border-stone-200',
    ];
    $dots = ['emerald' => 'bg-emerald-500', 'green' => 'bg-emerald-500', 'amber' => 'bg-amber-500', 'warning' => 'bg-amber-500', 'red' => 'bg-red-500', 'danger' => 'bg-red-500', 'sky' => 'bg-sky-500', 'info' => 'bg-sky-500', 'violet' => 'bg-violet-500', 'stone' => 'bg-stone-500', 'slate' => 'bg-stone-500'];
    $key = $variant;
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-semibold leading-none whitespace-nowrap '.($variants[$key] ?? $variants['stone'])]) }}>
    @if($dot)<span class="w-1.5 h-1.5 rounded-full {{ $dots[$key] ?? 'bg-stone-500' }}"></span>@endif{{ $slot }}
</span>
