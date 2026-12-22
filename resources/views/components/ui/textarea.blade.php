@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'value' => null,
    'rows' => 4,
    'hint' => null,
    'required' => false,
])
@php
    $inputId = $id ?: ($name ? 'field-'.str_replace(['[', ']', '_'], '-', $name) : null);
    $resolved = $name ? old($name, $value) : $value;
    $hasError = $name && $errors->has($name);
    $describedBy = trim(($hasError && $inputId ? $inputId.'-error ' : '').($hint && $inputId ? $inputId.'-hint' : ''));
    $inputClass = 'w-full rounded-xl border bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm transition focus:outline-none focus:ring-2 '
        .($hasError ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100');
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if($label)
        <label for="{{ $inputId }}" class="block text-sm font-semibold text-stone-700">
            {{ $label }} @if($required)<span class="text-red-500" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <textarea
        @if($name) name="{{ $name }}" @endif
        @if($inputId) id="{{ $inputId }}" @endif
        rows="{{ $rows }}"
        @if($required) required aria-required="true" @endif
        @if($hasError) aria-invalid="true" @endif
        @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except('class')->merge(['class' => $inputClass]) }}
    >{{ $resolved }}</textarea>
    @if($hint)
        <p @if($inputId) id="{{ $inputId }}-hint" @endif class="text-xs text-stone-500">{{ $hint }}</p>
    @endif
    @if($hasError)
        <p id="{{ $inputId }}-error" class="text-xs font-medium text-red-600">{{ $errors->first($name) }}</p>
    @endif
    <p data-client-error class="hidden text-xs font-medium text-red-600"></p>
</div>
