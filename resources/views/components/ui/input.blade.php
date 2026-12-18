@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'required' => false,
])
@php
    $inputId = $id ?: ($name ? 'field-'.str_replace(['[', ']', '_'], '-', $name) : null);
    $resolved = $name ? old($name, $value) : $value;
    $hasError = $name && $errors->has($name);
    $inputClass = 'w-full min-h-[48px] rounded-xl border bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm transition focus:outline-none focus:ring-2 disabled:bg-stone-100 disabled:text-stone-500 '
        .($hasError ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100');
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if($label)
        <label for="{{ $inputId }}" class="block text-sm font-semibold text-stone-700">
            {{ $label }} @if($required)<span class="text-red-500" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <input
        type="{{ $type }}"
        @if($name) name="{{ $name }}" @endif
        @if($inputId) id="{{ $inputId }}" @endif
        value="{{ $type === 'password' || $type === 'file' ? '' : $resolved }}"
        @if($required) required @endif
        @if($hasError) aria-invalid="true" aria-describedby="{{ $inputId }}-error" @endif
        {{ $attributes->except('class')->merge(['class' => $inputClass]) }}
    >
    @if($hint)
        <p class="text-xs text-stone-500">{{ $hint }}</p>
    @endif
    @if($hasError)
        <p id="{{ $inputId }}-error" class="text-xs font-medium text-red-600">{{ $errors->first($name) }}</p>
    @endif
</div>
