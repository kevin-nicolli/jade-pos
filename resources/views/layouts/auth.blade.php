<!DOCTYPE html>
@php
try { $shellSettings = settings(); } catch (\Throwable $e) { $shellSettings = null; }
@endphp
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', 'Sign in') | {{ config('app.name') }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#059669">
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/dropzone.css') }}">
    @vite('resources/sass/app.scss')
    @stack('page_css')
</head>
<body class="min-h-full bg-stone-50 text-stone-900 antialiased">
    <div class="flex min-h-[100dvh] flex-col">
        <header class="flex items-center justify-between px-4 py-4 sm:px-6">
            <a href="{{ url('/') }}" class="inline-flex items-center gap-2.5 rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-600 text-white shadow-sm"><x-ui.icon name="store" class="h-5 w-5" /></span>
                <span class="text-sm font-bold text-stone-900">{{ $shellSettings?->company_name ?: 'Jade POS' }}</span>
            </a>
            <span class="text-xs text-stone-400">Backoffice</span>
        </header>
        <main class="flex flex-1 items-center justify-center px-4 pb-10">
            <div class="w-full max-w-md">
                @yield('content')
            </div>
        </main>
        <footer class="pb-safe px-4 pb-4 text-center text-xs text-stone-400">
            {{ $shellSettings?->company_name ?: 'Jade Store' }} &copy; {{ date('Y') }}
        </footer>
    </div>
    @vite('resources/js/app.js')
    @stack('page_scripts')
</body>
</html>
