@extends('layouts.app')

@section('title', 'Print Barcode')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Print Barcode</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-5">
        <livewire:search-product />

        <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-800" role="note">
            <strong>NOTE: Product Code must be a number to generate barcodes!</strong>
        </div>

        <livewire:barcode.product-table />
    </div>
@endsection
