@extends('layouts.app')

@section('title', 'Create User')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item"><a href="{{ route('users.index') }}">Users</a></li>
        <li class="breadcrumb-item active">Create</li>
    </ol>
@endsection

@section('content')
    <form action="{{ route('users.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5" data-guard-unsaved>
        @csrf
        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
                <x-ui.card title="Account Details" subtitle="Login details and role assignment.">
                    <div class="admin-form-grid">
                        <x-ui.input label="Name" name="name" required :value="null" placeholder="Full name" autocomplete="name" autofocus enterkeyhint="next" />
                        <x-ui.input label="Email" name="email" type="email" required :value="null" placeholder="user@example.com" autocomplete="email" inputmode="email" enterkeyhint="next" data-email-normalize />
                    </div>
                    <div class="admin-form-grid">
                        <x-ui.input id="user-password" label="Password" name="password" type="password" required placeholder="Password" autocomplete="new-password" hint="At least 8 characters." enterkeyhint="next" />
                        <x-ui.input id="user-password-confirmation" label="Confirm Password" name="password_confirmation" type="password" required placeholder="Repeat password" autocomplete="new-password" enterkeyhint="done" />
                    </div>
                    <p class="mt-1 hidden text-xs font-medium" data-password-match="user-password" data-password-confirm="user-password-confirmation" role="status"></p>
                    <div class="admin-form-grid">
                        <x-ui.select label="Role" name="role" required placeholder="Select Role">
                            @foreach(\Spatie\Permission\Models\Role::where('name', '!=', 'Super Admin')->get() as $roleOption)
                                <option value="{{ $roleOption->name }}" @selected(old('role', null) == $roleOption->name)>{{ $roleOption->name }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.toggle label="Active account" name="is_active" on-value="1" off-value="2" :checked="old('is_active', 1) == 1" hint="Turn off to set this user as Inactive." />
                    </div>
                </x-ui.card>
            </div>
            <div class="space-y-5">
                <x-ui.card title="Profile Image" subtitle="PNG or JPG up to 500KB.">
                    <x-ui.dropzone variant="avatar" name="image" hint="PNG or JPG, up to 500KB." accept="image/png,image/jpeg" :max-size="500" :existing-folder="old('image')" />
                </x-ui.card>
            </div>
        </div>
        <div class="admin-sticky-actions">
            <a href="{{ route('users.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-ui.icon name="check" class="h-4 w-4" /> Create User</button>
        </div>
    </form>
@endsection
