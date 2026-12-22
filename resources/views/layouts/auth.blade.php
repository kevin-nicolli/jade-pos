<!DOCTYPE html>
@php
try { $shellSettings = settings(); } catch (\Throwable $e) { $shellSettings = null; }
$brandLogo = brand_logo_url($shellSettings?->site_logo ?? null);
@endphp
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <title>@yield('title', 'Sign in') | {{ config('app.name') }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#059669">
    <link rel="icon" href="{{ $brandLogo ?: asset('images/favicon.png') }}">
    @vite('resources/sass/app.scss')
    @stack('page_css')
</head>
<body class="min-h-full bg-stone-50 text-stone-900 antialiased">
    <div class="flex min-h-[100dvh] flex-col">
        <header class="flex items-center justify-between px-4 py-4 sm:px-6">
            <a href="{{ url('/') }}" class="relative inline-flex items-center gap-2.5 overflow-hidden rounded-xl px-1 py-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                @if($brandLogo)
                    <img src="{{ $brandLogo }}" alt="" aria-hidden="true" class="pointer-events-none absolute right-0 top-1/2 h-14 w-14 -translate-y-1/2 object-contain opacity-10" />
                    <span class="relative grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-xl border border-stone-200 bg-white p-1 shadow-sm">
                        <img src="{{ $brandLogo }}" alt="{{ $shellSettings?->company_name ?: 'Store' }} logo" class="h-full w-full object-contain" />
                    </span>
                @else
                    <span class="relative grid h-10 w-10 place-items-center rounded-xl bg-emerald-600 text-white shadow-sm"><x-ui.icon name="store" class="h-5 w-5" /></span>
                @endif
                <span class="relative text-sm font-bold text-stone-900">{{ $shellSettings?->company_name ?: 'Jade POS' }}</span>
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
    @stack('page_scripts')
</body>
</html>
