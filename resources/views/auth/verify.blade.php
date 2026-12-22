@extends('layouts.auth')

@section('title', 'Verify Email')

@section('content')
    <x-ui.card padding="p-5 sm:p-6">
        <div class="mb-4">
            <h1 class="text-xl font-bold tracking-tight text-stone-900">Verify your email</h1>
            <p class="mt-1 text-sm text-stone-500">Before proceeding, please check your email for a verification link.</p>
        </div>
        @if (session('resent'))
            <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800" role="status">A fresh verification link has been sent to your email address.</div>
        @endif
        <p class="text-sm text-stone-600">
            If you did not receive the email,
            <a href="{{ route('verification.resend') }}" class="font-semibold text-emerald-700 hover:underline">click here to request another</a>.
        </p>
    </x-ui.card>
@endsection
