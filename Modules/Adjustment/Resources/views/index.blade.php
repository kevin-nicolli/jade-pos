@extends('layouts.app')

@section('title', 'Adjustments')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Stock Adjustments</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('adjustments.create') }}" add-label="Add Adjustment" />
@endsection
