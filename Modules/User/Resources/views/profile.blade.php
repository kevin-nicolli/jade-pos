@extends('layouts.app')

@section('title', 'User Profile')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Profile</li>
    </ol>
@endsection

@section('content')
    <div class="grid gap-5 lg:grid-cols-2">
        <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data" class="space-y-5" data-guard-unsaved>
            @csrf
            @method('patch')
            <x-ui.card title="Profile Information" subtitle="Update your name, email and avatar.">
                <x-ui.dropzone variant="avatar" name="image" label="Profile Image" hint="PNG or JPG, up to 500KB." accept="image/png,image/jpeg" :max-size="500" :existing-url="auth()->user()->getFirstMediaUrl('avatars') ?: null" :existing-folder="old('image')" />
                <div class="mt-4 space-y-4">
                    <x-ui.input label="Name" name="name" required :value="auth()->user()->name" placeholder="Full name" autocomplete="name" enterkeyhint="next" />
                    <x-ui.input label="Email" name="email" type="email" required :value="auth()->user()->email" placeholder="you@example.com" autocomplete="email" inputmode="email" enterkeyhint="done" data-email-normalize />
                </div>
            </x-ui.card>
            <div class="admin-sticky-actions">
                <a href="{{ route('home') }}" class="btn btn-secondary">Back to dashboard</a>
                <button type="submit" class="btn btn-primary"><x-ui.icon name="check" class="h-4 w-4" /> Update Profile</button>
            </div>
        </form>

        <form action="{{ route('profile.update.password') }}" method="POST" class="space-y-5" data-guard-unsaved>
            @csrf
            @method('patch')
            <x-ui.card title="Change Password" subtitle="Use a strong password that you do not reuse elsewhere.">
                <div class="space-y-4">
                    <x-ui.input id="profile-current-password" label="Current Password" name="current_password" type="password" required placeholder="Current password" autocomplete="current-password" enterkeyhint="next" />
                    <x-ui.input id="profile-new-password" label="New Password" name="password" type="password" required placeholder="New password" autocomplete="new-password" hint="At least 8 characters." enterkeyhint="next" />
                    <x-ui.input id="profile-password-confirmation" label="Confirm Password" name="password_confirmation" type="password" required placeholder="Repeat new password" autocomplete="new-password" enterkeyhint="done" />
                </div>
                <p class="mt-1 hidden text-xs font-medium" data-password-match="profile-new-password" data-password-confirm="profile-password-confirmation" role="status"></p>
            </x-ui.card>
            <div class="admin-sticky-actions">
                <a href="{{ route('home') }}" class="btn btn-secondary">Back to dashboard</a>
                <button type="submit" class="btn btn-primary"><x-ui.icon name="shield" class="h-4 w-4" /> Update Password</button>
            </div>
        </form>
    </div>
@endsection
