@extends('layouts.app')

@section('title', 'Edit Role')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('roles.index') }}">Roles & Permissions</a></li>
        <li class="breadcrumb-item active">Edit</li>
    </ol>
@endsection

@section('content')
    <form action="{{ route('roles.update', $role) }}" method="POST" class="space-y-5" data-guard-unsaved>
        @csrf
        @method('patch')
        <x-ui.card title="Role Details" subtitle="Rename the role or update its permissions.">
            <x-ui.input label="Role Name" name="name" required :value="$role->name" placeholder="e.g. Cashier" enterkeyhint="next" autocomplete="off" />
        </x-ui.card>

        <x-ui.card title="Permissions" subtitle="Choose what this role can access.">
            @include('user::roles.partials.permissions', ['role' => $role])
        </x-ui.card>

        <div class="admin-sticky-actions">
            <span class="mr-auto text-xs font-medium text-stone-600" aria-live="polite"><span data-permission-selected-count>{{ $role->permissions->count() }}</span> permissions selected</span>
            <a href="{{ route('roles.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-ui.icon name="check" class="h-4 w-4" /> Update Role</button>
        </div>
    </form>
@endsection
