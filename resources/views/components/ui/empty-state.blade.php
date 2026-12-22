@props(['title' => 'No matching records', 'description' => 'Try changing your search or clearing the filters.', 'icon' => 'inbox'])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center gap-3 px-4 py-10 text-center']) }}>
    <div class="grid h-12 w-12 place-items-center rounded-2xl border border-stone-200 bg-stone-50 text-stone-400">
        <x-ui.icon :name="$icon" class="h-6 w-6" />
    </div>
    <div>
        <p class="text-sm font-semibold text-stone-800">{{ $title }}</p>
        <p class="mt-1 max-w-sm text-xs text-stone-500">{{ $description }}</p>
    </div>
    @if($slot->isNotEmpty())
        <div class="flex flex-wrap items-center justify-center gap-2">{{ $slot }}</div>
    @endif
</div>
