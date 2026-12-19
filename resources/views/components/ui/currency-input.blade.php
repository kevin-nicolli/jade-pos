@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'value' => null,
    'hint' => null,
    'required' => false,
    'placeholder' => '0.00',
])
@php
    try {
        $currency = settings()->currency;
        $symbol = $currency->symbol ?? '₱';
        $thousands = $currency->thousand_separator ?? ',';
        $decimal = $currency->decimal_separator ?? '.';
    } catch (\Throwable $e) {
        $symbol = '₱'; $thousands = ','; $decimal = '.';
    }
    $inputId = $id ?: ($name ? 'field-'.str_replace(['[', ']', '_'], '-', $name) : null);
    $resolved = $name ? old($name, $value) : $value;
    $hasError = $name && $errors->has($name);
    $numeric = is_numeric($resolved) ? (float) $resolved : null;
    $formatted = $numeric !== null ? number_format($numeric, 2, $decimal, $thousands) : (string) ($resolved ?? '');
    $describedBy = trim(($hasError && $inputId ? $inputId.'-error ' : '').($hint && $inputId ? $inputId.'-hint' : ''));
    $inputClass = 'w-full min-h-[48px] rounded-xl border bg-white pl-9 pr-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm transition focus:outline-none focus:ring-2 disabled:bg-stone-100 disabled:text-stone-500 '
        .($hasError ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100');
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if($label)
        <label for="{{ $inputId }}" class="block text-sm font-semibold text-stone-700">
            {{ $label }} @if($required)<span class="text-red-500" aria-hidden="true">*</span>@endif
        </label>
    @endif
    <div class="flex gap-2">
        <div class="relative min-w-0 flex-1">
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-stone-500">{{ $symbol }}</span>
            <input type="text" inputmode="decimal" autocomplete="off"
                @if($name) name="{{ $name }}" @endif
                @if($inputId) id="{{ $inputId }}" @endif
                value="{{ $formatted }}"
                placeholder="{{ $placeholder }}"
                @if($required) required aria-required="true" @endif
                @if($hasError) aria-invalid="true" @endif
                @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                data-currency-input
                data-symbol="{{ $symbol }}"
                data-thousands="{{ $thousands }}"
                data-decimal="{{ $decimal }}"
                {{ $attributes->except('class')->merge(['class' => $inputClass]) }}>
        </div>
        {{ $slot }}
    </div>
    @if($hint)
        <p @if($inputId) id="{{ $inputId }}-hint" @endif class="text-xs text-stone-500">{{ $hint }}</p>
    @endif
    @if($hasError)
        <p id="{{ $inputId }}-error" class="text-xs font-medium text-red-600">{{ $errors->first($name) }}</p>
    @endif
    <p data-client-error class="hidden text-xs font-medium text-red-600"></p>
</div>
