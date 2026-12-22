@php
    $adminRoutesWithoutBootstrapIcons = [
        'dashboard',
        'home',
        'settings.index',
        'profile.edit',
        'admin.products.import-review.index',
        'app.pos.held',
        'expense-categories.edit',
        'product-categories.edit',
        'users.create',
        'users.edit',
        'roles.create',
        'roles.edit',
    ];
@endphp
@vite('resources/sass/app.scss')
@unless(request()->routeIs(...$adminRoutesWithoutBootstrapIcons))
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
@endunless
@stack('datatable_styles')
@yield('third_party_stylesheets')
@stack('page_css')
@livewireStyles
