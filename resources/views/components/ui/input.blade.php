@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'required' => false,
    'prefix' => null,
    'suffix' => null,
    'preserveValue' => false,
])
@php
    $inputId = $id ?: ($name ? 'field-'.str_replace(['[', ']', '_'], '-', $name) : null);
    $resolved = $name ? old($name, $value) : $value;
    $hasError = $name && $errors->has($name);
    $isPassword = $type === 'password';
    $describedBy = trim(($hasError && $inputId ? $inputId.'-error ' : '').($hint && $inputId ? $inputId.'-hint' : ''));
    $inputClass = 'w-full min-h-[48px] rounded-xl border bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm transition focus:outline-none focus:ring-2 disabled:bg-stone-100 disabled:text-stone-500 '
        .($prefix ? 'pl-9 ' : '')
        .($suffix || $isPassword ? 'pr-10 ' : '')
        .($hasError ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100');
    $displayValue = ($isPassword && !$preserveValue) || $type === 'file' ? '' : $resolved;
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if($label)
        <label for="{{ $inputId }}" class="block text-sm font-semibold text-stone-700">
            {{ $label }} @if($required)<span class="text-red-500" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <div class="relative">
        @if($prefix)
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-stone-500">{{ $prefix }}</span>
        @endif
        <input
            type="{{ $type }}"
            @if($name) name="{{ $name }}" @endif
            @if($inputId) id="{{ $inputId }}" @endif
            value="{{ $displayValue }}"
            @if($required) required aria-required="true" @endif
            @if($hasError) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class')->merge(['class' => $inputClass]) }}
        >
        @if($suffix)
            <span class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-sm text-stone-500">{{ $suffix }}</span>
        @endif
        @if($isPassword)
            <button type="button" data-password-toggle data-target="{{ $inputId }}" class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-r-xl text-stone-500 hover:text-stone-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Show password" aria-pressed="false">
                <x-ui.icon name="eye" class="h-5 w-5" data-password-icon="show" />
                <x-ui.icon name="eye-off" class="hidden h-5 w-5" data-password-icon="hide" />
            </button>
        @endif
    </div>
    @if($hint)
        <p @if($inputId) id="{{ $inputId }}-hint" @endif class="text-xs text-stone-500">{{ $hint }}</p>
    @endif
    @if($hasError)
        <p id="{{ $inputId }}-error" class="text-xs font-medium text-red-600">{{ $errors->first($name) }}</p>
    @endif
    <p data-client-error class="{{ $hasError ? 'hidden' : 'hidden' }} text-xs font-medium text-red-600"></p>
</div>
