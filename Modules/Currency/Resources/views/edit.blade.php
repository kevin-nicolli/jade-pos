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
<form action="{{ route('currencies.update', $currency) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Currency Details" subtitle="Formatting applies to prices across the backoffice and POS.">
            <div class="admin-form-grid">
                <x-ui.input label="Currency Name" name="currency_name" required :value="isset($currency) ? $currency->currency_name : null" placeholder="e.g. Philippine Peso" />
                <x-ui.input label="Currency Code" name="code" required :value="isset($currency) ? $currency->code : null" placeholder="e.g. PHP" maxlength="10" />
            </div>
            <div class="admin-form-grid-3">
                <x-ui.input label="Symbol" name="symbol" required :value="isset($currency) ? $currency->symbol : null" placeholder="₱" />
                <x-ui.input label="Thousand Separator" name="thousand_separator" required :value="isset($currency) ? $currency->thousand_separator : null" placeholder="," />
                <x-ui.input label="Decimal Separator" name="decimal_separator" required :value="isset($currency) ? $currency->decimal_separator : null" placeholder="." />
            </div>
        </x-ui.card>
    <div class="admin-sticky-actions">
        <a href="{{ route('currencies.index') }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Currency</button>
    </div>
    </form>
@endsection
