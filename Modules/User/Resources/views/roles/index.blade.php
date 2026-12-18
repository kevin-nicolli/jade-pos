@extends('layouts.app')

@section('title', 'Roles & Permissions')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Roles & Permissions</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('roles.create') }}" add-label="Add Role" />
@endsection
