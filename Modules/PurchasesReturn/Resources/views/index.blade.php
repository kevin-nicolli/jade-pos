@extends('layouts.app')

@section('title', 'Purchase Returns')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Purchase Returns</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('purchase-returns.create') }}" add-label="Add Purchase Return" />
@endsection
