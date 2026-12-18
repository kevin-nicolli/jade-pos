@extends('layouts.app')

@section('title', 'Customers')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Customers</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('customers.create') }}" add-label="Add Customer" />
@endsection
