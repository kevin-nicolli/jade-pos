@extends('layouts.app')

@section('title', 'Quotations')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Quotations</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('quotations.create') }}" add-label="Add Quotation" />
@endsection
