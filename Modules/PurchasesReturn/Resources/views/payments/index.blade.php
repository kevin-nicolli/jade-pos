@extends('layouts.app')

@section('title', 'Purchase Return Payments')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.index') }}">Purchase Returns</a></li>
        <li class="breadcrumb-item"><a href="{{ route('purchase-returns.show', $purchase_return) }}">{{ $purchase_return->reference }}</a></li>
        <li class="breadcrumb-item active">Payments</li>
    </ol>
@endsection

@section('content')
    @php $addRoute = $purchase_return->due_amount > 0 ? route('purchase-return-payments.create', $purchase_return->id) : null; @endphp
    <x-ui.datatable :data-table="$dataTable" :add-route="$addRoute" add-label="Add Payment" />
@endsection
