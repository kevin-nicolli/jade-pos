@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'checked' => false,
    'onValue' => '1',
    'offValue' => '0',
    'hint' => null,
])
@php
    $inputId = $id ?: ($name ? 'field-'.str_replace(['[', ']', '_'], '-', $name) : null);
    $old = $name ? old($name) : null;
    $isChecked = $old !== null ? ((string) $old === (string) $onValue) : (bool) $checked;
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    <label for="{{ $inputId }}" class="flex min-h-[48px] cursor-pointer items-start gap-3 rounded-xl border border-stone-200 bg-white px-3 py-2.5 shadow-sm">
        <span class="relative mt-0.5 inline-flex shrink-0">
            @if($name)<input type="hidden" name="{{ $name }}" value="{{ $offValue }}">@endif
            <input type="checkbox" @if($name) name="{{ $name }}" @endif id="{{ $inputId }}" value="{{ $onValue }}"
                   class="peer sr-only" @checked($isChecked)>
            <span class="block h-7 w-12 rounded-full bg-stone-300 transition-colors peer-checked:bg-emerald-600 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-500 peer-focus-visible:ring-offset-2" aria-hidden="true"></span>
            <span class="pointer-events-none absolute left-1 top-1 h-5 w-5 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-5" aria-hidden="true"></span>
        </span>
        <span class="min-w-0">
            @if($label)<span class="block text-sm font-semibold text-stone-800">{{ $label }}</span>@endif
            @if($hint)<span class="mt-0.5 block text-xs text-stone-500">{{ $hint }}</span>@endif
        </span>
    </label>
</div>
