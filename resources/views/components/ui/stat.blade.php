@props(['label', 'value', 'icon' => null, 'tone' => 'emerald', 'hint' => null])
@php
    $tones = [
        'emerald' => 'bg-emerald-50 text-emerald-700 border-emerald-100',
        'amber' => 'bg-amber-50 text-amber-700 border-amber-100',
        'sky' => 'bg-sky-50 text-sky-700 border-sky-100',
        'violet' => 'bg-violet-50 text-violet-700 border-violet-100',
        'red' => 'bg-red-50 text-red-700 border-red-100',
        'stone' => 'bg-stone-100 text-stone-700 border-stone-200',
    ];
@endphp
<div {{ $attributes->merge(['class' => 'bg-white border border-stone-200 rounded-2xl shadow-sm p-4 sm:p-5']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">{{ $label }}</div>
            <div class="mt-1.5 text-xl font-bold tracking-tight text-stone-900 tabular-nums sm:text-2xl">{{ $value }}</div>
            @if($hint)
                <div class="mt-1 text-xs text-stone-500">{{ $hint }}</div>
            @endif
        </div>
        @if($icon)
            <div class="grid h-11 w-11 shrink-0 place-items-center rounded-xl border {{ $tones[$tone] ?? $tones['emerald'] }}">
                <x-ui.icon :name="$icon" class="h-5 w-5" />
            </div>
        @endif
    </div>
    {{ $slot }}
</div>
