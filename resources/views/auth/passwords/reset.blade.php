@extends('layouts.auth')

@section('title', 'Reset Password')

@section('content')
    <x-ui.card padding="p-5 sm:p-6">
        <div class="mb-5">
            <h1 class="text-xl font-bold tracking-tight text-stone-900">Choose a new password</h1>
            <p class="mt-1 text-sm text-stone-500">Enter your email and new password below.</p>
        </div>
        <form method="post" action="{{ url('/password/reset') }}" class="space-y-4" data-guard-unsaved>
            @csrf
            <input type="hidden" name="token" value="{{ $token ?? old('token') }}">
            <div class="space-y-1.5">
                <label for="email" class="block text-sm font-semibold text-stone-700">Email <span class="text-red-500">*</span></label>
                <input id="email" type="email" name="email" value="{{ $email ?? old('email') }}" placeholder="you@example.com" autocomplete="email" inputmode="email" required class="w-full min-h-[48px] rounded-xl border {{ $errors->has('email') ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100' }} bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:outline-none focus:ring-2">
                @error('email')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="space-y-1.5">
                <label for="password" class="block text-sm font-semibold text-stone-700">New Password <span class="text-red-500">*</span></label>
                <input id="password" type="password" name="password" placeholder="New password" autocomplete="new-password" required class="w-full min-h-[48px] rounded-xl border {{ $errors->has('password') ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100' }} bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:outline-none focus:ring-2">
                @error('password')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="space-y-1.5">
                <label for="password_confirmation" class="block text-sm font-semibold text-stone-700">Confirm Password <span class="text-red-500">*</span></label>
                <input id="password_confirmation" type="password" name="password_confirmation" placeholder="Repeat new password" autocomplete="new-password" required class="w-full min-h-[48px] rounded-xl border {{ false ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100' }} bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:outline-none focus:ring-2">
            </div>
            <button type="submit" class="btn btn-primary min-h-[48px] w-full"><x-ui.icon name="check" class="h-4 w-4" /> Reset Password</button>
        </form>
        <div class="mt-4 text-center text-xs">
            <a href="{{ route('login') }}" class="font-semibold text-emerald-700 hover:underline">Back to sign in</a>
        </div>
    </x-ui.card>
@endsection
