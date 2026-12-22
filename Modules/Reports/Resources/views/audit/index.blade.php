@extends('layouts.app')

@section('title', 'Audit History')

@section('breadcrumb')
    <ol class="breadcrumb border-0 m-0">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Audit History</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-4">
        <div class="rounded-xl border border-stone-200 bg-white p-3 shadow-sm sm:p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-stone-900">Filter audit history</h2>
                    <p class="text-xs text-stone-500">This page is read-only. It shows recorded changes.</p>
                </div>
            </div>

            <form method="GET" action="{{ route('audit-history.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" data-audit-filter-form>
                @if($filters['record'] !== '')
                    <input type="hidden" name="record" value="{{ $filters['record'] }}">
                @endif

                <div class="space-y-1">
                    <label for="audit-filter-record-type" class="block text-xs font-semibold text-stone-700">Record type</label>
                    <select id="audit-filter-record-type" name="record_type" class="min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="">All record types</option>
                        @foreach($recordTypes as $value => $label)
                            <option value="{{ $value }}" @selected($filters['record_type'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="space-y-1">
                    <label for="audit-filter-record-id" class="block text-xs font-semibold text-stone-700">Record ID</label>
                    <input id="audit-filter-record-id" type="number" min="1" step="1" name="record_id" value="{{ $filters['record_id'] }}" placeholder="Any ID" class="min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>

                <div class="space-y-1">
                    <label for="audit-filter-user" class="block text-xs font-semibold text-stone-700">User</label>
                    <select id="audit-filter-user" name="user_id" class="min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="">All users</option>
                        <option value="system" @selected($filters['user_id'] === 'system')>System</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}" @selected($filters['user_id'] === (string) $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="space-y-1">
                    <label for="audit-filter-action" class="block text-xs font-semibold text-stone-700">Action</label>
                    <select id="audit-filter-action" name="action" class="min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                        <option value="">All actions</option>
                        @foreach($actions as $action)
                            <option value="{{ $action }}" @selected($filters['action'] === strtolower((string) $action))>{{ \Illuminate\Support\Str::headline((string) $action) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="space-y-1">
                    <label for="audit-filter-reason" class="block text-xs font-semibold text-stone-700">Reason</label>
                    <input id="audit-filter-reason" type="search" name="reason" value="{{ $filters['reason'] }}" placeholder="Search reason text" autocomplete="off" class="min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 placeholder:text-stone-400 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>

                <div class="space-y-1">
                    <label for="audit-filter-date-from" class="block text-xs font-semibold text-stone-700">Date from</label>
                    <input id="audit-filter-date-from" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>

                <div class="space-y-1">
                    <label for="audit-filter-date-to" class="block text-xs font-semibold text-stone-700">Date to</label>
                    <input id="audit-filter-date-to" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="min-h-[44px] w-full rounded-xl border border-stone-300 bg-white px-3 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                </div>

                <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-3 xl:col-span-4">
                    <button type="submit" class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-emerald-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2">
                        Apply filters
                    </button>
                    <a href="{{ route('audit-history.index') }}" class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-stone-300 bg-white px-4 text-sm font-semibold text-stone-700 shadow-sm hover:bg-stone-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                        Clear
                    </a>
                </div>
            </form>
        </div>

        <x-ui.datatable :data-table="$dataTable" />
    </div>
@endsection
