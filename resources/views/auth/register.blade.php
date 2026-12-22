@extends('layouts.auth')

@section('title', 'Register')

@section('content')
    <x-ui.card padding="p-5 sm:p-6">
        <div class="mb-5">
            <h1 class="text-xl font-bold tracking-tight text-stone-900">Create your account</h1>
            <p class="mt-1 text-sm text-stone-500">Register to get started.</p>
        </div>
        <form method="post" action="{{ url('/register') }}" class="space-y-4">
            @csrf
            <x-ui.input id="name" label="Name" name="name" required :value="old('name')" placeholder="Full name" autocomplete="name" enterkeyhint="next" />
            <x-ui.input id="email" label="Email" name="email" type="email" required :value="old('email')" placeholder="you@example.com" autocomplete="email" inputmode="email" data-email-normalize enterkeyhint="next" />
            <x-ui.input id="password" label="Password" name="password" type="password" required placeholder="Password" autocomplete="new-password" hint="At least 8 characters." enterkeyhint="next" />
            <x-ui.input id="password_confirmation" label="Confirm Password" name="password_confirmation" type="password" required placeholder="Repeat password" autocomplete="new-password" enterkeyhint="done" />
            <p class="hidden text-xs font-medium" data-password-match="password" data-password-confirm="password_confirmation" role="status"></p>
            <button type="submit" class="btn btn-primary min-h-[48px] w-full">Register</button>
        </form>
        <div class="mt-4 text-center text-xs">
            <a href="{{ route('login') }}" class="font-semibold text-emerald-700 hover:underline">I already have a membership.</a>
        </div>
    </x-ui.card>
@endsection
