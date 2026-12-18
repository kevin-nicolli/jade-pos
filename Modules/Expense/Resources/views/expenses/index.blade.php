@extends('layouts.app')

@section('title', 'Expenses')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Expenses</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('expenses.create') }}" add-label="Add Expense" />
@endsection
