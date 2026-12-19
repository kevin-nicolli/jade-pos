@props([
    'steps' => [],
    'active' => 1,
])
<div data-step-bar data-step-active="{{ $active }}" class="rounded-2xl border border-stone-200 bg-white p-2 shadow-sm">
    <ol class="flex items-center gap-1 overflow-x-auto">
        @foreach($steps as $step)
            @php $number = is_array($step) ? ($step['number'] ?? $loop->iteration) : $loop->iteration; $label = is_array($step) ? ($step['label'] ?? '') : $step; @endphp
            <li class="min-w-0 flex-1">
                <button type="button" data-step-target="{{ $number }}" class="flex min-h-[48px] w-full items-center gap-1.5 rounded-xl px-1.5 py-2 text-left text-[11px] font-semibold leading-tight text-stone-500 transition-colors hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 sm:gap-2 sm:px-2.5 sm:text-xs @if((int) $active === (int) $number) bg-emerald-50 text-emerald-800 @endif">
                    <span data-step-dot class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full border border-stone-300 bg-white text-[11px] font-bold text-stone-600">{{ $number }}</span>
                    <span class="min-w-0 whitespace-normal break-words sm:truncate">{{ $label }}</span>
                </button>
            </li>
        @endforeach
    </ol>
</div>
