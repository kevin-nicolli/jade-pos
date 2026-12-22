@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'options' => [],
    'selected' => null,
    'placeholder' => 'Select an option',
    'searchPlaceholder' => 'Search…',
    'emptyText' => 'No matches found',
    'hint' => null,
    'required' => false,
])
@php
    $inputId = $id ?: ($name ? 'field-'.str_replace(['[', ']', '_'], '-', $name) : null);
    $resolved = $name ? old($name, $selected) : $selected;
    if (is_object($resolved)) { $resolved = $resolved->id ?? null; }
    $resolved = $resolved === null ? '' : (string) $resolved;
    $normalized = [];
    foreach ($options as $key => $opt) {
        if (is_array($opt)) {
            $val = $opt['value'] ?? $opt['id'] ?? $key;
            $lab = $opt['label'] ?? $opt['name'] ?? '';
            $sub = $opt['subtitle'] ?? null;
        } else {
            $val = $key;
            $lab = $opt;
            $sub = null;
        }
        $normalized[] = ['value' => (string) $val, 'label' => (string) $lab, 'subtitle' => $sub];
    }
    $selectedOption = null;
    foreach ($normalized as $opt) {
        if ($opt['value'] === $resolved) { $selectedOption = $opt; break; }
    }
    $hasError = $name && $errors->has($name);
    $describedBy = trim(($hasError && $inputId ? $inputId.'-error ' : '').($hint && $inputId ? $inputId.'-hint' : ''));
    $triggerClass = 'w-full min-h-[48px] rounded-xl border bg-white px-3 py-2 pr-10 text-left text-sm shadow-sm transition focus:outline-none focus:ring-2 disabled:bg-stone-100 '
        .($hasError ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100');
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }} data-combobox
     data-combobox-required="{{ $required ? '1' : '0' }}"
     data-placeholder="{{ $placeholder }}">
    @if($label)
        <label for="{{ $inputId }}" class="block text-sm font-semibold text-stone-700">
            {{ $label }} @if($required)<span class="text-red-500" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <div class="relative">
        <input type="hidden" name="{{ $name }}" id="{{ $inputId }}-value" value="{{ $resolved }}" data-combobox-value>
        <button type="button" id="{{ $inputId }}" data-combobox-toggle
                class="{{ $triggerClass }} @if(!$selectedOption) text-stone-400 @else text-stone-900 @endif"
                aria-haspopup="listbox" aria-expanded="false"
                @if($required) aria-required="true" @endif
                @if($hasError) aria-invalid="true" @endif
                @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
            <span data-combobox-label class="block truncate">{{ $selectedOption['label'] ?? $placeholder }}</span>
        </button>
        <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-stone-400">
            <x-ui.icon name="chevron-down" class="h-4 w-4" />
        </span>
        <div data-combobox-backdrop class="fixed inset-0 z-[94] hidden bg-stone-900/40 sm:hidden"></div>
    <div data-combobox-panel class="fixed inset-x-0 bottom-0 z-[95] hidden max-h-[78dvh] flex-col overflow-hidden rounded-t-2xl border border-stone-200 bg-white shadow-2xl sm:absolute sm:inset-x-auto sm:bottom-auto sm:left-0 sm:top-full sm:z-50 sm:mt-1.5 sm:max-h-72 sm:w-full sm:rounded-xl">
        <div class="flex items-center justify-between gap-2 border-b border-stone-100 px-3 py-2 sm:hidden">
            <span class="text-sm font-semibold text-stone-700">{{ $label ?: 'Select' }}</span>
            <button type="button" data-combobox-close class="inline-flex h-11 w-11 items-center justify-center rounded-xl text-stone-500 hover:bg-stone-100" aria-label="Close options">
                <x-ui.icon name="x" class="h-5 w-5" />
            </button>
        </div>
        <div class="border-b border-stone-100 p-2.5">
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-stone-400"><x-ui.icon name="search" class="h-4 w-4" /></span>
                <input type="search" data-combobox-search class="min-h-[48px] w-full rounded-xl border border-stone-300 bg-white pl-9 pr-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100" placeholder="{{ $searchPlaceholder }}" autocomplete="off">
            </div>
        </div>
        <div role="listbox" aria-label="{{ $label ?: $name }}" class="min-h-0 flex-1 overflow-y-auto p-1.5">
            @foreach($normalized as $opt)
                <button type="button" role="option" data-combobox-option
                        data-value="{{ $opt['value'] }}"
                        data-label="{{ $opt['label'] }}"
                        aria-selected="{{ $opt['value'] === $resolved ? 'true' : 'false' }}"
                        class="flex min-h-[48px] w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-sm transition-colors hover:bg-stone-50 focus:bg-emerald-50 focus:outline-none {{ $opt['value'] === $resolved ? 'bg-emerald-50 font-semibold text-emerald-800' : 'text-stone-700' }}">
                    <span class="min-w-0">
                        <span class="block truncate">{{ $opt['label'] }}</span>
                        @if($opt['subtitle'])<span class="block truncate text-xs text-stone-500">{{ $opt['subtitle'] }}</span>@endif
                    </span>
                    <span data-combobox-check class="text-emerald-600 {{ $opt['value'] === $resolved ? '' : 'invisible' }}" aria-hidden="true">✓</span>
                </button>
            @endforeach
            <p data-combobox-empty class="{{ count($normalized) ? 'hidden' : '' }} px-3 py-6 text-center text-sm text-stone-500">{{ $emptyText }}</p>
        </div>
        </div>
    </div>
    @if($hint)
        <p @if($inputId) id="{{ $inputId }}-hint" @endif class="text-xs text-stone-500">{{ $hint }}</p>
    @endif
    @if($hasError)
        <p id="{{ $inputId }}-error" class="text-xs font-medium text-red-600">{{ $errors->first($name) }}</p>
    @endif
    <p data-client-error class="hidden text-xs font-medium text-red-600"></p>
</div>
