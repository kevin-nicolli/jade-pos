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
                <div class="flex flex-col items-center gap-3 sm:flex-row sm:items-start">
                    <img class="h-24 w-24 shrink-0 rounded-full border border-stone-200 object-cover" src="{{ auth()->user()->getFirstMediaUrl('avatars') ?: asset('images/person.png') }}" alt="Profile image">
                    <div class="w-full space-y-1.5">
                        <label for="image" class="block text-sm font-semibold text-stone-700">Profile Image</label>
                        <input id="image" type="file" name="image" accept="image/png,image/jpeg" data-max-file-size="500KB" class="block w-full text-sm text-stone-600 file:mr-3 file:min-h-[44px] file:rounded-xl file:border-0 file:bg-stone-100 file:px-4 file:text-sm file:font-semibold file:text-stone-700 hover:file:bg-stone-200">
                        <p class="text-xs text-stone-500">PNG or JPG, up to 500KB.</p>
                        @error('image')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="mt-4 space-y-4">
                    <x-ui.input label="Name" name="name" required :value="auth()->user()->name" placeholder="Full name" autocomplete="name" />
                    <x-ui.input label="Email" name="email" type="email" required :value="auth()->user()->email" placeholder="you@example.com" autocomplete="email" inputmode="email" />
                </div>
            </x-ui.card>
            <div class="admin-sticky-actions">
                <a href="{{ route('home') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><x-ui.icon name="check" class="h-4 w-4" /> Update Profile</button>
            </div>
        </form>

        <form action="{{ route('profile.update.password') }}" method="POST" class="space-y-5" data-guard-unsaved>
            @csrf
            @method('patch')
            <x-ui.card title="Change Password" subtitle="Use a strong password that you do not reuse elsewhere.">
                <div class="space-y-4">
                    <x-ui.input label="Current Password" name="current_password" type="password" required placeholder="Current password" autocomplete="current-password" />
                    <x-ui.input label="New Password" name="password" type="password" required placeholder="New password" autocomplete="new-password" />
                    <x-ui.input label="Confirm Password" name="password_confirmation" type="password" required placeholder="Repeat new password" autocomplete="new-password" />
                </div>
            </x-ui.card>
            <div class="admin-sticky-actions">
                <a href="{{ route('home') }}" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><x-ui.icon name="shield" class="h-4 w-4" /> Update Password</button>
            </div>
        </form>
    </div>
@endsection

@push('page_scripts')
    @include('includes.filepond-js')
@endpush
