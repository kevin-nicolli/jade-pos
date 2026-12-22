@props(['reportType' => 'dashboard', 'preset' => '30d', 'channel' => 'all', 'embedded' => false])

@unless($embedded)
    @once
        @push('page_scripts')
            @vite('resources/js/analytics-workspace.js')
        @endpush
    @endonce
@endunless

<section
    {{ $attributes->merge(['class' => 'relative overflow-hidden rounded-2xl border border-stone-800 bg-stone-900 text-stone-100 shadow-sm']) }}
    data-insights-root
    data-report-type="{{ $reportType }}"
    data-preset="{{ $preset }}"
    data-channel="{{ in_array($channel, ['all', 'b2c', 'b2b'], true) ? $channel : 'all' }}"
    data-insights-url="{{ route('analytics.insights') }}"
    data-regenerate-url="{{ route('analytics.insights.regenerate') }}"
    aria-label="Business insights"
>
    <div class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-emerald-500/15 blur-3xl" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -bottom-24 left-1/4 h-48 w-48 rounded-full bg-amber-400/10 blur-3xl" aria-hidden="true"></div>

    <div class="relative p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-2.5">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-emerald-400/15 text-emerald-300 ring-1 ring-inset ring-emerald-300/25">
                    <x-ui.icon name="sparkles" class="h-5 w-5" />
                </span>
                <div class="min-w-0">
                    <h3 class="text-sm font-bold tracking-tight text-white sm:text-base">Business brief</h3>
                    <p class="mt-0.5 text-[11px] text-stone-400">
                        <span data-insights-source-label>Rule-based analysis</span>
                        <span aria-hidden="true"> · </span>
                        <span data-insights-range-label>Selected period</span>
                    </p>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-1.5">
                <span data-insights-source class="inline-flex items-center rounded-full border border-white/15 bg-white/10 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-stone-200">Loading</span>
                <button type="button" data-insights-regenerate class="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl border border-white/15 bg-white/5 px-3 text-xs font-semibold text-stone-200 transition hover:bg-white/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300 disabled:cursor-wait disabled:opacity-60">
                    <x-ui.icon name="refresh" class="h-4 w-4" />
                    <span data-insights-regenerate-label>Regenerate</span>
                </button>
            </div>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-5">
            <div class="min-w-0 lg:col-span-3">
                <p data-insights-summary class="text-sm leading-relaxed text-stone-200 sm:text-[15px]">Building your business brief…</p>
                <div data-insights-notice class="mt-3 hidden rounded-xl border border-amber-300/25 bg-amber-300/10 px-3 py-2 text-xs font-medium text-amber-100" role="status"></div>
            </div>
            <div class="min-w-0 border-t border-white/10 pt-4 lg:col-span-2 lg:border-l lg:border-t-0 lg:pl-4 lg:pt-0">
                <div class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-300">Recommended actions</div>
                <ul data-insights-recommendations class="mt-2.5 space-y-2 text-xs leading-relaxed text-stone-300 sm:text-sm">
                    <li class="flex gap-2">
                        <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-400"></span>
                        <span>Reading store signals…</span>
                    </li>
                </ul>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-white/10 pt-3 text-[10px] text-stone-400">
            <span data-insights-meta>Loading…</span>
            <span>Aggregated store data only. No customer details.</span>
        </div>
    </div>
</section>
