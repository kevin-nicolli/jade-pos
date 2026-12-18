@props(['message' => null, 'type' => 'success'])
@php
    $isError = in_array($type, ['error', 'danger', 'red'], true);
    $isWarning = in_array($type, ['warning', 'amber'], true);
    $isInfo = in_array($type, ['info', 'sky', 'question'], true);
    $tone = $isError ? 'border-red-200 bg-red-600 text-white' : ($isWarning ? 'border-amber-300 bg-amber-400 text-stone-950' : ($isInfo ? 'border-sky-200 bg-sky-600 text-white' : 'border-emerald-200 bg-emerald-600 text-white'));
@endphp
<div data-toast-region class="pointer-events-none fixed inset-x-3 top-3 z-[100] flex flex-col items-end gap-2 sm:left-auto sm:right-5 sm:top-5 sm:w-auto">
    @if($message || session('success') || session('error') || session('warning') || session('status'))
        <div data-toast class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border px-4 py-3 text-sm font-semibold shadow-lg {{ $tone }}" role="status">
            <span class="mt-0.5 shrink-0"><x-ui.icon :name="$isError ? 'alert' : ($isWarning ? 'alert' : 'check')" class="h-4 w-4" /></span>
            <span class="min-w-0 flex-1 leading-5">{{ $message ?? session('success') ?? session('status') ?? session('error') ?? session('warning') }}</span>
            <button type="button" data-toast-close class="-mr-1 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg hover:bg-black/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/70" aria-label="Dismiss notification">
                <x-ui.icon name="x" class="h-4 w-4" />
            </button>
        </div>
    @endif
</div>
