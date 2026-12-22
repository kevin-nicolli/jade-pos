@props(['tone' => 'info', 'icon' => null, 'dismissible' => false, 'role' => null])

@php
    $key = strtolower((string) $tone);
    $key = match ($key) {
        'error', 'red', 'danger' => 'danger',
        'warning', 'amber' => 'warning',
        'success', 'emerald', 'green' => 'success',
        default => 'info',
    };
    $palettes = [
        'danger' => [
            'box' => 'border-rose-200 bg-rose-50 text-rose-800',
            'icon' => 'bg-rose-100 text-rose-700',
            'close' => 'text-rose-500 hover:bg-rose-100 hover:text-rose-800',
            'default' => 'alert',
        ],
        'warning' => [
            'box' => 'border-amber-200 bg-amber-50 text-amber-900',
            'icon' => 'bg-amber-100 text-amber-800',
            'close' => 'text-amber-600 hover:bg-amber-100 hover:text-amber-900',
            'default' => 'alert',
        ],
        'success' => [
            'box' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
            'icon' => 'bg-emerald-100 text-emerald-700',
            'close' => 'text-emerald-600 hover:bg-emerald-100 hover:text-emerald-900',
            'default' => 'check',
        ],
        'info' => [
            'box' => 'border-sky-200 bg-sky-50 text-sky-800',
            'icon' => 'bg-sky-100 text-sky-700',
            'close' => 'text-sky-600 hover:bg-sky-100 hover:text-sky-900',
            'default' => 'info',
        ],
    ];
    $palette = $palettes[$key];
    $iconName = $icon ?: $palette['default'];
    $resolvedRole = $role ?: ($key === 'danger' ? 'alert' : 'status');
@endphp

<div {{ $attributes->merge(['class' => 'ui-alert flex items-start gap-3 rounded-xl border px-4 py-3 text-sm font-medium shadow-sm ' . $palette['box'], 'role' => $resolvedRole]) }} data-alert>
    <span class="mt-0.5 grid h-6 w-6 shrink-0 place-items-center rounded-lg {{ $palette['icon'] }}">
        <x-ui.icon :name="$iconName" class="h-3.5 w-3.5" />
    </span>
    <div class="min-w-0 flex-1 leading-relaxed">{{ $slot }}</div>
    @if($dismissible)
        <button type="button" data-dismiss="alert" class="-mr-1 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg transition-colors {{ $palette['close'] }}" aria-label="Dismiss message">
            <x-ui.icon name="x" class="h-4 w-4" />
        </button>
    @endif
</div>
