@extends('layouts.app')

@section('title', 'Edit Currency')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('currencies.index') }}">Currencies</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    <x-ui.drawer id="currencyEditDrawer" title="Edit Currency" subtitle="Formatting applies to prices across the backoffice and POS." :open="true" :close-href="route('currencies.index')" max-width="sm:max-w-lg">
        <form action="{{ route('currencies.update', $currency) }}" method="POST" class="space-y-4" data-guard-unsaved data-currency-form>
            @csrf
            @method('patch')
            <div class="admin-form-grid">
                <x-ui.input label="Currency Name" name="currency_name" required :value="$currency->currency_name" placeholder="e.g. Philippine Peso" autocomplete="off" enterkeyhint="next" data-autofocus />
                <x-ui.input label="Currency Code" name="code" required :value="$currency->code" placeholder="e.g. PHP" maxlength="10" autocomplete="off" enterkeyhint="next" data-uppercase />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Symbol" name="symbol" required :value="$currency->symbol" placeholder="₱" autocomplete="off" enterkeyhint="next" />
                <x-ui.input label="Thousand Separator" name="thousand_separator" required :value="$currency->thousand_separator" placeholder="," autocomplete="off" maxlength="3" hint="Use a comma, dot or space." />
                <x-ui.input label="Decimal Separator" name="decimal_separator" required :value="$currency->decimal_separator" placeholder="." autocomplete="off" maxlength="3" hint="Use a dot or comma." />
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-semibold text-stone-500">Separator preset:</span>
                <button type="button" class="btn btn-secondary min-h-[40px] px-3 text-xs" data-currency-preset data-thousand="," data-decimal=".">1,234.56</button>
                <button type="button" class="btn btn-secondary min-h-[40px] px-3 text-xs" data-currency-preset data-thousand="." data-decimal=",">1.234,56</button>
            </div>
            <div class="rounded-xl border border-stone-200 bg-stone-50 p-3 text-sm text-stone-700" aria-live="polite">
                <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">Live preview</p>
                <p class="mt-1 font-semibold text-stone-900 tabular-nums" data-currency-preview>₱1,234.56</p>
            </div>
            <x-ui.input label="Exchange Rate" name="exchange_rate" type="number" min="0" step="any" inputmode="decimal" :value="$currency->exchange_rate" placeholder="1.00" hint="Optional. Rate relative to the default currency." />
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-4">
                <a href="{{ route('currencies.index') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Currency</button>
            </div>
        </form>
    </x-ui.drawer>
@endsection
