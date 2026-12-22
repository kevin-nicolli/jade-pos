@props(['title' => null, 'subtitle' => null, 'spec' => null, 'padding' => 'p-4 sm:p-5'])

<x-ui.card :title="$title" :subtitle="$subtitle" :padding="$padding" {{ $attributes->merge(['class' => 'min-w-0']) }}>
    <x-slot:actions>{{ $actions ?? '' }}</x-slot:actions>

    <div class="min-w-0" data-analytics-chart-root>
        @if($spec)
            <script type="application/json" data-chart-spec>{!! json_encode($spec, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
        @endif
        <div class="relative h-64 w-full sm:h-80">
            <canvas data-analytics-canvas role="img" aria-label="{{ $title ?: 'Analytics chart' }}"></canvas>
        </div>
        <div class="mt-3 overflow-x-auto" data-analytics-table></div>
    </div>
</x-ui.card>
