@php
    $today = today(config('app.timezone') ?: 'UTC');
    $presets = [
        'today' => ['label' => 'Today', 'from' => $today->toDateString(), 'to' => $today->toDateString()],
        '7d' => ['label' => '7D', 'from' => $today->copy()->subDays(6)->toDateString(), 'to' => $today->toDateString()],
        '30d' => ['label' => '30D', 'from' => $today->copy()->subDays(29)->toDateString(), 'to' => $today->toDateString()],
        'this-month' => ['label' => 'This Month', 'from' => $today->copy()->startOfMonth()->toDateString(), 'to' => $today->toDateString()],
    ];
@endphp
<div x-data {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-1.5']) }} data-testid="date-presets">
    <span class="text-xs font-semibold uppercase tracking-wide text-stone-500">Quick range</span>
    @foreach($presets as $key => $preset)
        <button type="button"
                class="btn btn-sm btn-secondary min-h-[44px]"
                data-testid="date-preset-{{ $key }}"
                x-on:click="$wire.set('start_date', '{{ $preset['from'] }}', false); $wire.set('end_date', '{{ $preset['to'] }}', false); $wire.generateReport()">
            {{ $preset['label'] }}
        </button>
    @endforeach
</div>
