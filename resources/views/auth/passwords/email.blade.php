@extends('layouts.auth')

@section('title', 'Reset Password')

@section('content')
    <x-ui.card padding="p-5 sm:p-6">
        <div class="mb-5">
            <h1 class="text-xl font-bold tracking-tight text-stone-900">Reset your password</h1>
            <p class="mt-1 text-sm text-stone-500">Enter your email and we will send a password reset link.</p>
        </div>
        @if (session('status'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800" role="status">{{ session('status') }}</div>
        @endif
        <form method="post" action="{{ url('/password/email') }}" class="space-y-4" data-guard-unsaved>
            @csrf
            <div class="space-y-1.5">
                <label for="email" class="block text-sm font-semibold text-stone-700">Email <span class="text-red-500">*</span></label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" inputmode="email" required class="w-full min-h-[48px] rounded-xl border {{ $errors->has('email') ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100' }} bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:outline-none focus:ring-2">
                @error('email')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-primary min-h-[48px] w-full"><x-ui.icon name="document" class="h-4 w-4" /> Send Password Reset Link</button>
        </form>
        <div class="mt-4 text-center text-xs">
            <a href="{{ route('login') }}" class="font-semibold text-emerald-700 hover:underline">Back to sign in</a>
        </div>
    </x-ui.card>
@endsection
