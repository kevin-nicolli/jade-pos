@extends('layouts.auth')

@section('title', 'Confirm Password')

@section('content')
    <x-ui.card padding="p-5 sm:p-6">
        <div class="mb-5">
            <h1 class="text-xl font-bold tracking-tight text-stone-900">Confirm your password</h1>
            <p class="mt-1 text-sm text-stone-500">Please confirm your password before continuing.</p>
        </div>
        <form method="POST" action="{{ route('password.confirm') }}" class="space-y-4">
            @csrf
            <x-ui.input id="password" label="Password" name="password" type="password" required placeholder="Enter your password" autocomplete="current-password" data-auth-autofocus enterkeyhint="done" />
            <button type="submit" class="btn btn-primary min-h-[48px] w-full"><x-ui.icon name="shield" class="h-4 w-4" /> Confirm Password</button>
        </form>
        <div class="mt-4 text-center text-xs">
            <a href="{{ route('password.request') }}" class="font-semibold text-emerald-700 hover:underline">Forgot password?</a>
        </div>
    </x-ui.card>
@endsection
