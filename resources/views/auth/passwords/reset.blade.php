@extends('layouts.auth')

@section('title', 'Reset Password')

@section('content')
    <x-ui.card padding="p-5 sm:p-6">
        <div class="mb-5">
            <h1 class="text-xl font-bold tracking-tight text-stone-900">Choose a new password</h1>
            <p class="mt-1 text-sm text-stone-500">Enter your email and new password below.</p>
        </div>
        <form method="post" action="{{ url('/password/reset') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token ?? old('token') }}">
            <x-ui.input id="email" label="Email" name="email" type="email" required :value="$email ?? null" placeholder="you@example.com" autocomplete="email" inputmode="email" data-email-normalize enterkeyhint="next" />
            <x-ui.input id="password" label="New Password" name="password" type="password" required placeholder="New password" autocomplete="new-password" hint="At least 8 characters." enterkeyhint="next" />
            <x-ui.input id="password_confirmation" label="Confirm Password" name="password_confirmation" type="password" required placeholder="Repeat new password" autocomplete="new-password" enterkeyhint="done" />
            <p class="hidden text-xs font-medium" data-password-match="password" data-password-confirm="password_confirmation" role="status"></p>
            <button type="submit" class="btn btn-primary min-h-[48px] w-full"><x-ui.icon name="check" class="h-4 w-4" /> Reset Password</button>
        </form>
        <div class="mt-4 text-center text-xs">
            <a href="{{ route('login') }}" class="font-semibold text-emerald-700 hover:underline">Back to sign in</a>
        </div>
    </x-ui.card>
@endsection
