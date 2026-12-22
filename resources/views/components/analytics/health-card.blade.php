@props(['health' => []])

@php
    $health = array_merge([
        'mood' => 'ok',
        'label' => 'Watch',
        'headline' => 'Store health is loading',
        'summary' => 'Store checks update when analytics finish loading.',
        'range_label' => 'Selected period',
        'factors' => [],
    ], $health);
    $mood = in_array($health['mood'], ['good', 'ok', 'bad'], true) ? $health['mood'] : 'ok';
    $factorTones = ['good' => 'Healthy', 'ok' => 'Watch', 'bad' => 'Action'];
@endphp

<section {{ $attributes->merge(['class' => 'health-card relative overflow-hidden rounded-2xl border p-4 shadow-sm sm:p-5']) }}
         data-health-root
         data-health-mood="{{ $mood }}"
         aria-label="Store health">
    <div class="pointer-events-none absolute -right-12 -top-16 h-40 w-40 rounded-full bg-current opacity-[0.06]" aria-hidden="true"></div>
    <div class="relative flex flex-col gap-4 lg:flex-row lg:items-center">
        <div class="flex min-w-0 items-center gap-3.5 sm:gap-4">
            <div class="health-face-wrap grid h-16 w-16 shrink-0 place-items-center rounded-2xl border">
                <x-analytics.health-face class="h-10 w-10" />
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="health-chip inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.12em]" data-health-label>{{ $health['label'] }}</span>
                    <span class="text-[11px] font-semibold text-stone-500" data-health-range>{{ $health['range_label'] }}</span>
                </div>
                <h3 class="mt-1 text-base font-black tracking-tight text-stone-900 sm:text-lg" data-health-headline>{{ $health['headline'] }}</h3>
                <p class="mt-0.5 text-xs leading-relaxed text-stone-600" data-health-summary>{{ $health['summary'] }}</p>
            </div>
        </div>

        <div class="grid flex-1 grid-cols-2 gap-2 sm:grid-cols-4" data-health-factors>
            @foreach($health['factors'] as $factor)
                <div class="health-factor rounded-xl border px-3 py-2" data-health-factor="{{ $factor['key'] ?? '' }}" data-status="{{ $factor['status'] ?? 'ok' }}">
                    <div class="flex items-center justify-between gap-1.5">
                        <span class="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wide">
                            <span class="health-factor-dot h-1.5 w-1.5 rounded-full" aria-hidden="true"></span>
                            {{ $factor['label'] ?? '' }}
                        </span>
                        <span class="text-[9px] font-bold uppercase tracking-wide opacity-70">{{ $factorTones[$factor['status'] ?? 'ok'] ?? 'Watch' }}</span>
                    </div>
                    <div class="mt-1 text-xs font-semibold leading-snug" data-health-factor-detail>{{ $factor['detail'] ?? '' }}</div>
                </div>
            @endforeach
        </div>
    </div>
</section>
