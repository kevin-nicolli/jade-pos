@extends('layouts.auth')

@section('title', 'Login')

@section('content')
    <x-ui.card class="p-0 sm:p-0" padding="p-5 sm:p-6">
        <div class="mb-5">
            <h1 class="text-xl font-bold tracking-tight text-stone-900">Sign in</h1>
            <p class="mt-1 text-sm text-stone-500">Access the Jade Store backoffice.</p>
        </div>
        @if(Session::has('account_deactivated'))
            <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ Session::get('account_deactivated') }}</div>
        @endif
        <form id="login" method="post" action="{{ url('/login') }}" class="space-y-4">
            @csrf
            <div class="space-y-1.5">
                <label for="email" class="block text-sm font-semibold text-stone-700">Email <span class="text-red-500">*</span></label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" inputmode="email" required class="w-full min-h-[48px] rounded-xl border {{ $errors->has('email') ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100' }} bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:outline-none focus:ring-2">
                @error('email')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <div class="space-y-1.5">
                <label for="password" class="block text-sm font-semibold text-stone-700">Password <span class="text-red-500">*</span></label>
                <div class="relative">
                    <input id="password" type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required class="w-full min-h-[48px] rounded-xl border {{ $errors->has('password') ? 'border-red-400 focus:border-red-500 focus:ring-red-100' : 'border-stone-300 focus:border-emerald-500 focus:ring-emerald-100' }} bg-white px-3 py-2 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:outline-none focus:ring-2 pr-16">
                    <button type="button" id="togglePassword" class="absolute inset-y-0 right-0 inline-flex min-w-[48px] items-center justify-center rounded-r-xl px-3 text-xs font-semibold text-stone-500 hover:text-stone-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Show password">Show</button>
                </div>
                @error('password')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
            </div>
            <button id="submit" type="submit" class="btn btn-primary min-h-[48px] w-full">
                <span>Sign in</span>
                <span id="spinner" class="hidden h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" role="status" aria-label="Signing in"></span>
            </button>
        </form>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs">
            <a href="{{ route('password.request') }}" class="font-semibold text-emerald-700 hover:underline">Forgot password?</a>
            <a href="{{ url('/') }}" class="text-stone-500 hover:text-stone-800">Back to store</a>
        </div>
    </x-ui.card>
@endsection

@push('page_scripts')
    <script>
        (function () {
            var login = document.getElementById('login');
            var submit = document.getElementById('submit');
            var email = document.getElementById('email');
            var password = document.getElementById('password');
            var spinner = document.getElementById('spinner');
            var toggle = document.getElementById('togglePassword');

            toggle && toggle.addEventListener('click', function () {
                var show = password.type === 'password';
                password.type = show ? 'text' : 'password';
                toggle.textContent = show ? 'Hide' : 'Show';
                toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            });

            login && login.addEventListener('submit', function () {
                submit.disabled = true;
                email.readOnly = true;
                password.readOnly = true;
                spinner && spinner.classList.remove('hidden');
                HTMLFormElement.prototype.submit.call(login);
            });

            setTimeout(function () {
                if (!submit) return;
                submit.disabled = false;
                email.readOnly = false;
                password.readOnly = false;
                spinner && spinner.classList.add('hidden');
            }, 3000);
        })();
    </script>
@endpush
