@extends('layouts.app')

@section('title', 'Edit Unit')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('units.index') }}">Units</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
<form action="{{ route('units.update', $unit) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('put')
        <x-ui.card title="Unit Details" subtitle="Units are used for product quantities and conversions.">
            <div class="admin-form-grid">
                <x-ui.input label="Unit Name" name="name" required :value="isset($unit) ? $unit->name : null" placeholder="e.g. Kilogram" />
                <x-ui.input label="Short Name" name="short_name" required :value="isset($unit) ? $unit->short_name : null" placeholder="e.g. kg" />
            </div>
            <div class="admin-form-grid">
                <x-ui.input label="Operator" name="operator" :value="isset($unit) ? $unit->operator : null" placeholder="e.g. * / + -" hint="Optional operator used for unit conversion." />
                <x-ui.input label="Operation Value" name="operation_value" type="number" step="any" min="0" inputmode="decimal" :value="isset($unit) ? $unit->operation_value : null" placeholder="Enter a number" />
            </div>
        </x-ui.card>
    <div class="admin-sticky-actions">
        <a href="{{ route('units.index') }}" class="btn btn-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Update Unit</button>
    </div>
    </form>
@endsection
