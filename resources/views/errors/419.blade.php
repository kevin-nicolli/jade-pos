<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>419 — Page Expired | {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    @vite('resources/sass/app.scss')
</head>
<body class="flex min-h-screen items-center justify-center bg-stone-50 px-4 py-10 text-stone-900 antialiased">
    <div class="w-full max-w-md rounded-2xl border border-stone-200 bg-white p-6 text-center shadow-sm">
        <p class="text-5xl font-extrabold tracking-tight text-emerald-700 tabular-nums">419</p>
        <h1 class="mt-3 text-lg font-bold text-stone-900">Page Expired</h1>
        <p class="mt-1 text-sm text-stone-500">Your session expired. Refresh the page and try again.</p>
        <div class="mt-5 flex flex-wrap items-center justify-center gap-2">
            <a href="{{ url('/') }}" class="btn btn-primary">Back to Home</a>
            <button type="button" onclick="window.history.back()" class="btn btn-secondary">Go Back</button>
        </div>
    </div>
</body>
</html>
