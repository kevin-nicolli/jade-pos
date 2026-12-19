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
        <form method="post" action="{{ url('/password/email') }}" class="space-y-4">
            @csrf
            <x-ui.input id="email" label="Email" name="email" type="email" required :value="old('email')" placeholder="you@example.com" autocomplete="email" inputmode="email" data-email-normalize data-auth-autofocus enterkeyhint="send" hint="Use the email address linked to your account." />
            <button type="submit" class="btn btn-primary min-h-[48px] w-full"><x-ui.icon name="document" class="h-4 w-4" /> Send Password Reset Link</button>
        </form>
        <div class="mt-4 text-center text-xs">
            <a href="{{ route('login') }}" class="font-semibold text-emerald-700 hover:underline">Back to sign in</a>
        </div>
    </x-ui.card>
@endsection
