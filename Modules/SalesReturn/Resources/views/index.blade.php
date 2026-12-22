@extends('layouts.app')

@section('title', 'Sale Returns')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Sale Returns</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('sale-returns.create') }}" add-label="Add Sale Return" />
@endsection
