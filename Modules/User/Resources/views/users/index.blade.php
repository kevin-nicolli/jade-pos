@extends('layouts.app')

@section('title', 'Users')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Users</li>
    </ol>
@endsection

@section('content')
    <x-ui.datatable :data-table="$dataTable" add-route="{{ route('users.create') }}" add-label="Add User" />
@endsection
