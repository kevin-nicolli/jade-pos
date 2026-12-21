@props(['reportType' => 'dashboard', 'channel' => 'all'])

@once
    @push('page_scripts')
        @vite('resources/js/analytics.js')
    @endpush
@endonce

@php
    $channel = \Modules\Sale\Entities\Sale::normalizeChannel($channel ?? 'all');
    $askFallback = app(\App\Services\Analytics\AnalyticsAskService::class)
        ->fallbackFor('Profit vs Expenses (30d)', '30d', null, null, $channel);
    $askChips = [
        ['label' => 'Profit vs Expenses (30d)', 'range' => '30d'],
        ['label' => 'Peak Hours', 'range' => '30d'],
        ['label' => 'B2C vs B2B Margin', 'range' => '30d'],
        ['label' => 'Top 10 Profit Items', 'range' => '30d'],
    ];
    $askInputId = 'ask-question-' . $reportType;
    $askRangeId = 'ask-range-' . $reportType;
@endphp

<section {{ $attributes->merge(['class' => 'rounded-2xl border border-emerald-100 bg-gradient-to-br from-white to-emerald-50/60 p-4 shadow-sm sm:p-5']) }}
         data-ask-root
         data-report-type="{{ $reportType }}"
         data-channel="{{ $channel }}"
         data-ask-url="{{ route('analytics.ask') }}"
         data-pin-url="{{ route('analytics.pin') }}"
         aria-label="Ask Your Data">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="flex items-center gap-2 text-base font-bold text-stone-900">
                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-xl bg-emerald-600 text-white"><x-ui.icon name="chart" class="h-4 w-4" /></span>
                Ask Your Data
            </h2>
            <p class="mt-1 text-xs text-stone-500">Ask a question in plain language and get a live, interactive chart from aggregated store metrics.</p>
        </div>
        <span class="rounded-full border border-emerald-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700">Read-only analytics</span>
    </div>

    <form class="mt-4 space-y-3" data-ask-form>
        <div class="flex flex-col gap-2 sm:flex-row sm:items-stretch">
            <label class="sr-only" for="{{ $askInputId }}">Ask a question about your store data</label>
            <input id="{{ $askInputId }}"
                   name="question"
                   type="text"
                   maxlength="300"
                   required
                   autocomplete="off"
                   enterkeyhint="send"
                   data-ask-input
                   placeholder="e.g. Profit vs expenses this month, or peak selling hours"
                   class="min-h-[48px] min-w-0 flex-1 rounded-xl border border-stone-300 bg-white px-3.5 text-base text-stone-900 shadow-sm placeholder:text-stone-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/30">

            <div class="flex gap-2">
                <label class="sr-only" for="{{ $askRangeId }}">Date range</label>
                <select id="{{ $askRangeId }}"
                        name="date_range"
                        data-ask-range
                        class="min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 text-sm font-medium text-stone-700 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
                    <option value="30d" selected>Last 30d</option>
                    <option value="7d">Last 7d</option>
                    <option value="today">Today</option>
                    <option value="this_month">This month</option>
                </select>
                <button type="submit" data-ask-submit class="btn btn-primary min-h-[48px] shrink-0 px-4">
                    <x-ui.icon name="search" class="h-4 w-4" />
                    <span data-ask-submit-label>Ask</span>
                </button>
            </div>
        </div>

        <div class="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="Suggested questions">
            @foreach($askChips as $chip)
                <button type="button"
                        data-ask-chip
                        data-range="{{ $chip['range'] }}"
                        class="min-h-[40px] shrink-0 rounded-full border border-stone-200 bg-white px-3 text-xs font-semibold text-stone-700 shadow-sm transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    {{ $chip['label'] }}
                </button>
            @endforeach
        </div>
    </form>

    <div class="mt-2 min-h-[20px] text-xs font-medium text-stone-500" data-ask-status role="status" aria-live="polite"></div>

    <div class="mt-3 hidden" data-ask-result aria-live="polite">
        <div class="rounded-2xl border border-stone-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="text-base font-bold leading-snug text-stone-900 sm:text-lg" data-ask-title></h3>
                    <p class="mt-1 text-xs text-stone-500" data-ask-range-label></p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                    <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700" data-ask-source></span>
                    <span class="hidden rounded-full border border-stone-200 bg-stone-50 px-2.5 py-1 text-[11px] font-semibold text-stone-600" data-ask-cached></span>
                </div>
            </div>

            <div class="mt-3 hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800" data-ask-notice role="status"></div>

            <p class="mt-3 text-sm leading-relaxed text-stone-700" data-ask-summary></p>

            <div class="mt-4" data-ask-chart-wrap>
                <x-analytics.chart-card padding="p-3 sm:p-4" />
            </div>

            <div class="mt-4">
                <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Recommended actions</div>
                <ul class="mt-2 space-y-1.5 text-sm leading-relaxed text-stone-700" data-ask-recommendations></ul>
            </div>

            <div class="mt-4 flex flex-wrap gap-2 border-t border-stone-100 pt-4">
                <button type="button" data-ask-export class="btn btn-secondary min-h-[44px]">
                    <x-ui.icon name="download" class="h-4 w-4" /> Export CSV
                </button>
                <button type="button" data-ask-pin class="btn btn-secondary min-h-[44px]">
                    <x-ui.icon name="plus" class="h-4 w-4" /> <span data-ask-pin-label>Pin to Dashboard</span>
                </button>
            </div>
            <div class="mt-2 min-h-[18px] text-xs font-medium text-stone-600" data-ask-action-status role="status" aria-live="polite"></div>
        </div>
    </div>

    <script type="application/json" data-ask-fallback>{!! json_encode($askFallback, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
</section>
