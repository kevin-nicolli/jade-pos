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
            <div class="space-y-1.5">
                <label for="password" class="block text-sm font-semibold text-stone-700">Password <span class="text-red-500">*</span></label>
                <input id="password" type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required class="w-full min-h-[48px] rounded-xl border {{ $errors->has('password') ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100' }} bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:outline-none focus:ring-2">
                @error('password')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-primary min-h-[48px] w-full"><x-ui.icon name="shield" class="h-4 w-4" /> Confirm Password</button>
        </form>
        <div class="mt-4 text-center text-xs">
            <a href="{{ route('password.request') }}" class="font-semibold text-emerald-700 hover:underline">Forgot password?</a>
        </div>
    </x-ui.card>
@endsection
