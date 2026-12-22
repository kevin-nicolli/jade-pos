@extends('layouts.app')

@section('title', 'Create Role')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('roles.index') }}">Roles & Permissions</a></li>
        <li class="breadcrumb-item active">Create</li>
    </ol>
@endsection

@section('content')
    <form action="{{ route('roles.store') }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        <x-ui.card title="Role Details" subtitle="Name the role and select its permissions.">
            <x-ui.input label="Role Name" name="name" required :value="null" placeholder="e.g. Cashier" autofocus enterkeyhint="next" autocomplete="off" />
        </x-ui.card>

        <x-ui.card title="Permissions" subtitle="Choose what this role can access.">
            @include('user::roles.partials.permissions', ['role' => null])
        </x-ui.card>

        <div class="admin-sticky-actions">
            <span class="mr-auto text-xs font-medium text-stone-600" aria-live="polite"><span data-permission-selected-count>0</span> permissions selected</span>
            <a href="{{ route('roles.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-ui.icon name="check" class="h-4 w-4" /> Create Role</button>
        </div>
    </form>
@endsection
