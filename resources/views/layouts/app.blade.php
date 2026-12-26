@php
    $pageTitle = html_entity_decode(trim($__env->yieldContent('title')) ?: 'Backoffice', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $routeName = request()->route()?->getName();
    $backUrl = null;
    if ($routeName) {
        $paymentBack = [
            'sale-payments' => 'sales.index',
            'purchase-payments' => 'purchases.index',
            'sale-return-payments' => 'sale-returns.index',
            'purchase-return-payments' => 'purchase-returns.index',
        ];
        foreach ($paymentBack as $prefix => $target) {
            if (str_starts_with($routeName, $prefix) && Route::has($target)) {
                $backUrl = route($target);
                break;
            }
        }
        if (!$backUrl && $routeName === 'quotation-sales.create' && Route::has('quotations.index')) {
            $backUrl = route('quotations.index');
        }
        if (!$backUrl && $routeName === 'barcode.print' && Route::has('products.index')) {
            $backUrl = route('products.index');
        }
        if (!$backUrl && preg_match('/^(.+)\.(create|edit|show)$/', $routeName, $matches) && Route::has($matches[1].'.index')) {
            $backUrl = route($matches[1].'.index');
        }
    }

    $toastMessage = null;
    $toastType = 'success';
    if (session()->has('alert.config')) {
        $alertConfig = json_decode((string) session()->pull('alert.config'), true);
        if (is_array($alertConfig)) {
            $toastMessage = $alertConfig['title'] ?? $alertConfig['text'] ?? null;
            $toastType = $alertConfig['icon'] ?? 'success';
        }
    } elseif (session('success') || session('status') || session('error') || session('warning')) {
        $toastMessage = session('success') ?? session('status') ?? session('error') ?? session('warning');
        $toastType = session('error') ? 'error' : (session('warning') ? 'warning' : 'success');
    }
    try { $shellSettings = settings(); } catch (\Throwable $e) { $shellSettings = null; }
    $brandLogo = brand_logo_url($shellSettings?->site_logo ?? null);
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <title>{{ $pageTitle }} | {{ config('app.name') }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#059669">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ $brandLogo ?: asset('images/favicon.png') }}">
    @include('includes.main-css')
</head>
<body class="min-h-full bg-stone-50 text-stone-900 antialiased" data-admin-shell>
    <a href="#admin-main" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-[120] focus:rounded-xl focus:bg-white focus:px-4 focus:py-3 focus:text-sm focus:font-semibold focus:text-emerald-700 focus:shadow-lg">Skip to content</a>

    {{-- Mobile top bar --}}
    <header class="fixed inset-x-0 top-0 z-40 flex h-14 items-center gap-2 border-b border-stone-200 bg-white/95 px-2 backdrop-blur lg:hidden">
        <button type="button" data-admin-menu-open class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-stone-700 hover:bg-stone-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Open navigation" aria-controls="admin-sidebar" aria-expanded="false">
            <x-ui.icon name="menu" class="h-6 w-6" />
        </button>
        <div class="min-w-0 flex-1 truncate text-sm font-bold text-stone-900">{{ $pageTitle }}</div>
        @if($shellSettings?->enable_pos)
            @can('create_pos_sales')
                <a href="{{ route('app.pos.index') }}" class="inline-flex h-12 shrink-0 items-center gap-1.5 rounded-xl bg-emerald-600 px-3 text-xs font-bold text-white shadow-sm hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2">
                    <x-ui.icon name="cart" class="h-4 w-4" /> POS
                </a>
            @endcan
        @endif
    </header>

    {{-- Mobile overlay --}}
    <div data-admin-overlay class="fixed inset-0 z-40 hidden bg-stone-900/50 backdrop-blur-[2px] lg:hidden" aria-hidden="true"></div>

    {{-- Sidebar --}}
    <aside id="admin-sidebar" data-admin-sidebar class="admin-sidebar fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col border-r border-stone-800 bg-stone-900 text-stone-300 shadow-2xl transition-transform duration-200 lg:w-64 lg:translate-x-0 lg:shadow-none" aria-label="Main navigation">
        <div class="flex h-16 shrink-0 items-center gap-2.5 border-b border-stone-800 px-3">
            <a href="{{ route('dashboard') }}" class="relative flex min-w-0 flex-1 items-center gap-2.5 overflow-hidden rounded-xl px-1 py-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                @if($brandLogo)
                    <img src="{{ $brandLogo }}" alt="" aria-hidden="true" class="pointer-events-none absolute right-0 top-1/2 h-16 w-16 -translate-y-1/2 object-contain opacity-10" />
                    <span class="relative grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-xl border border-stone-700 bg-stone-800 p-1 shadow-sm">
                        <img src="{{ $brandLogo }}" alt="{{ $shellSettings?->company_name ?: 'Store' }} logo" class="h-full w-full object-contain" />
                    </span>
                @else
                    <span class="relative grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-emerald-500 text-white shadow-sm"><x-ui.icon name="store" class="h-5 w-5" /></span>
                @endif
                <span class="admin-sidebar-label relative min-w-0">
                    <span class="block truncate text-sm font-bold text-white">{{ $shellSettings?->company_name ?: 'Jade POS' }}</span>
                    <span class="block truncate text-[10px] font-semibold uppercase tracking-wider text-stone-400">Backoffice</span>
                </span>
            </a>
            <button type="button" data-admin-menu-close class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-stone-400 hover:bg-stone-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 lg:hidden" aria-label="Close navigation">
                <x-ui.icon name="x" class="h-5 w-5" />
            </button>
            <button type="button" data-admin-sidebar-toggle class="hidden h-12 w-12 shrink-0 items-center justify-center rounded-xl text-stone-400 hover:bg-stone-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 lg:inline-flex" aria-label="Collapse sidebar" title="Collapse sidebar" aria-expanded="true">
                <x-ui.icon name="chevron-left" class="h-5 w-5 admin-collapse-icon" />
            </button>
        </div>

        <nav class="admin-sidebar-nav min-h-0 flex-1 overflow-y-auto overscroll-contain py-2" aria-label="Backoffice sections">
            @include('layouts.menu')
        </nav>

        <div class="shrink-0 border-t border-stone-800 p-3">
            <div class="flex items-center gap-2.5 rounded-xl px-1">
                <img src="{{ auth()->user()->getFirstMediaUrl('avatars') ?: asset('images/person.png') }}" alt="" class="h-9 w-9 shrink-0 rounded-full border border-stone-700 bg-stone-800 object-cover">
                <div class="admin-sidebar-label min-w-0 flex-1">
                    <div class="truncate text-xs font-semibold text-white">{{ auth()->user()->name }}</div>
                    <div class="truncate text-[11px] text-stone-400">{{ auth()->user()->email }}</div>
                </div>
                <div class="admin-sidebar-label flex shrink-0 items-center gap-1">
                    <a href="{{ route('profile.edit') }}" class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-stone-400 hover:bg-stone-800 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Profile" title="Profile"><x-ui.icon name="user" class="h-4 w-4" /></a>
                    <form id="logout-form" action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-lg text-stone-400 hover:bg-stone-800 hover:text-red-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Log out" title="Log out"><x-ui.icon name="logout" class="h-4 w-4" /></button>
                    </form>
                </div>
            </div>
        </div>
    </aside>

    <div class="admin-content min-h-screen pt-14 lg:pl-64 lg:pt-0">
        <div class="mx-auto flex min-h-screen w-full max-w-[1600px] flex-col px-3 pb-8 pt-3 sm:px-5 sm:pt-4 lg:px-6 lg:pt-6">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 sm:mb-4">
                <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2">
                    @if($backUrl)
                        <a href="{{ $backUrl }}" class="inline-flex min-h-[48px] items-center gap-1.5 rounded-xl border border-stone-200 bg-white px-3 text-xs font-semibold text-stone-700 shadow-sm hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" data-testid="back-to-list">
                            <x-ui.icon name="chevron-left" class="h-4 w-4" /> Back to list
                        </a>
                    @endif
                    @hasSection('breadcrumb')
                        <nav class="hidden min-w-0 md:block" aria-label="Breadcrumb">
                            @yield('breadcrumb')
                        </nav>
                    @endif
                </div>
                <div class="hidden items-center gap-2 sm:flex">
                    @if($shellSettings?->enable_pos && !in_array($routeName, ['home', 'dashboard', 'app.pos.held'], true))
                        @can('create_pos_sales')
                            <a href="{{ route('app.pos.index') }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2">
                                <x-ui.icon name="cart" class="h-4 w-4" /> Open POS
                            </a>
                        @endcan
                    @endif
                </div>
            </div>

            <div class="mb-4 hidden lg:block">
                <h1 class="truncate text-2xl font-bold tracking-tight text-stone-900">{{ $pageTitle }}</h1>
            </div>

            @if($errors->any() && !request()->routeIs('login', 'register', 'password.*'))
                <x-ui.alert tone="danger" class="mb-4" data-error-summary>
                    <p class="font-semibold">Please fix the highlighted fields.</p>
                    <ul class="mt-1.5 list-inside list-disc space-y-0.5 text-xs">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </x-ui.alert>
            @endif

            <main id="admin-main" class="min-w-0 flex-1">
                @yield('content')
            </main>

            <footer class="mt-8 flex flex-wrap items-center justify-between gap-2 border-t border-stone-200 pt-4 text-[11px] text-stone-400">
                <span>{{ $shellSettings?->company_name ?: 'Jade Store' }} &copy; {{ date('Y') }}</span>
                <span class="tabular-nums">Backoffice</span>
            </footer>
        </div>
    </div>

    <x-ui.toast :message="$toastMessage" :type="$toastType" />
    <x-ui.confirm-modal />
    @if(session()->has('inbox_reviewed'))
        <div data-inbox-reviewed="{{ json_encode(session('inbox_reviewed')) }}" hidden></div>
    @endif
    @include('includes.main-js')
</body>
</html>
