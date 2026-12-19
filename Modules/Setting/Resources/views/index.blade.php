@php use Modules\Currency\Entities\Currency; @endphp
@extends('layouts.app')

@section('title', 'Edit Settings')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Settings</li>
    </ol>
@endsection

@section('content')
    <div class="grid gap-5 xl:grid-cols-3">
        <div class="space-y-5 xl:col-span-2">
            <x-ui.card title="General Settings" subtitle="Default currency used across the backoffice and POS.">
                <form action="{{ route('settings.update') }}" method="POST" class="space-y-4" data-guard-unsaved>
                    @csrf
                    @method('patch')
                    <div class="admin-form-grid">
                        <x-ui.select label="Default Currency" name="default_currency_id" required :selected="$settings->default_currency_id">
                            @foreach(Currency::all() as $currency)
                                <option value="{{ $currency->id }}" @selected(old('default_currency_id', $settings->default_currency_id) == $currency->id)>{{ $currency->currency_name }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.select label="Default Currency Position" name="default_currency_position" required :selected="$settings->default_currency_position">
                            <option value="prefix" @selected(old('default_currency_position', $settings->default_currency_position) === 'prefix')>Prefix</option>
                            <option value="suffix" @selected(old('default_currency_position', $settings->default_currency_position) === 'suffix')>Suffix</option>
                        </x-ui.select>
                    </div>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save Changes</button>
                </form>
            </x-ui.card>

            <x-ui.card title="POS Settings" subtitle="Enable checkout and choose what happens after a POS sale.">
                <form action="{{ route('settings.pos.update') }}" method="POST" class="space-y-4" data-guard-unsaved>
                    @csrf
                    @method('patch')
                    <div class="space-y-3">
                        <label class="flex min-h-[48px] cursor-pointer items-center justify-between gap-3 rounded-xl border border-stone-200 px-3 py-2">
                            <span class="text-sm font-medium text-stone-800">Enable POS</span>
                            <input type="checkbox" id="enable_pos" name="enable_pos" value="1" class="h-5 w-5 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" @checked(old('enable_pos', $settings->enable_pos))>
                        </label>
                        <label class="flex min-h-[48px] cursor-pointer items-center justify-between gap-3 rounded-xl border border-stone-200 px-3 py-2">
                            <span class="text-sm font-medium text-stone-800">Enable Order Tax</span>
                            <input type="checkbox" id="enable_order_tax" name="enable_order_tax" value="1" class="h-5 w-5 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" @checked(old('enable_order_tax', $settings->enable_order_tax))>
                        </label>
                        <label class="flex min-h-[48px] cursor-pointer items-center justify-between gap-3 rounded-xl border border-stone-200 px-3 py-2">
                            <span class="text-sm font-medium text-stone-800">Enable Order Discount</span>
                            <input type="checkbox" id="enable_order_discount" name="enable_order_discount" value="1" class="h-5 w-5 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" @checked(old('enable_order_discount', $settings->enable_order_discount))>
                        </label>
                        <label class="flex min-h-[48px] cursor-pointer items-center justify-between gap-3 rounded-xl border border-stone-200 px-3 py-2">
                            <span class="text-sm font-medium text-stone-800">Enable Shipping</span>
                            <input type="checkbox" id="enable_shipping" name="enable_shipping" value="1" class="h-5 w-5 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" @checked(old('enable_shipping', $settings->enable_shipping))>
                        </label>
                    </div>
                    <x-ui.select label="POS Success Redirect Route" name="pos_redirect_route" required :selected="$settings->pos_redirect_route">
                        <option value="sale_index" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'sale_index')>Sale Index</option>
                        <option value="sale_details" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'sale_details')>Sale Details</option>
                        <option value="sale_invoice" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'sale_invoice')>Sale Invoice</option>
                        <option value="sale_invoice_full" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'sale_invoice_full')>Sale Invoice Full</option>
                        <option value="pos_index" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'pos_index')>POS Index</option>
                    </x-ui.select>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save Changes</button>
                </form>
            </x-ui.card>

            <x-ui.card title="Company Information" subtitle="Shown on invoices, receipts and reports.">
                <form action="{{ route('settings.info.update') }}" method="POST" class="space-y-4" data-guard-unsaved>
                    @csrf
                    @method('patch')
                    <div class="admin-form-grid-3">
                        <x-ui.input label="Company Name" name="company_name" required :value="$settings->company_name" placeholder="Jade Store" />
                        <x-ui.input label="Company Email" name="company_email" type="email" required :value="$settings->company_email" placeholder="store@example.com" inputmode="email" />
                        <x-ui.input label="Company Phone" name="company_phone" type="tel" required :value="$settings->company_phone" placeholder="Contact number" inputmode="tel" />
                    </div>
                    <x-ui.input label="Notification Email" name="notification_email" type="email" required :value="$settings->notification_email" placeholder="alerts@example.com" inputmode="email" />
                    <x-ui.textarea label="Company Address" name="company_address" rows="2" :value="$settings->company_address" placeholder="Store address" />
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save Changes</button>
                </form>
            </x-ui.card>

            @if (session()->has('settings_smtp_message'))
                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800" role="alert">{{ session('settings_smtp_message') }}</div>
            @endif
            <x-ui.card title="Mail Settings" subtitle="SMTP settings used for quotation and notification emails.">
                <form action="{{ route('settings.smtp.update') }}" method="POST" class="space-y-4" data-guard-unsaved>
                    @csrf
                    @method('patch')
                    <div class="admin-form-grid-3">
                        <x-ui.input label="MAIL_MAILER" name="mail_mailer" required :value="old('mail_mailer', env('MAIL_MAILER'))" placeholder="smtp" />
                        <x-ui.input label="MAIL_HOST" name="mail_host" required :value="old('mail_host', env('MAIL_HOST'))" placeholder="smtp.example.com" />
                        <x-ui.input label="MAIL_PORT" name="mail_port" type="number" required :value="old('mail_port', env('MAIL_PORT'))" placeholder="587" inputmode="numeric" />
                    </div>
                    <div class="admin-form-grid-3">
                        <x-ui.input label="MAIL_USERNAME" name="mail_username" :value="old('mail_username', env('MAIL_USERNAME'))" autocomplete="off" />
                        <div class="space-y-1.5">
                            <label for="field-mail-password" class="block text-sm font-semibold text-stone-700">MAIL_PASSWORD</label>
                            <input id="field-mail-password" type="password" name="mail_password" value="{{ old('mail_password', env('MAIL_PASSWORD')) }}" autocomplete="new-password" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                            @error('mail_password')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.input label="MAIL_ENCRYPTION" name="mail_encryption" :value="old('mail_encryption', env('MAIL_ENCRYPTION'))" placeholder="tls" />
                    </div>
                    <div class="admin-form-grid">
                        <x-ui.input label="MAIL_FROM_ADDRESS" name="mail_from_address" type="email" :value="old('mail_from_address', env('MAIL_FROM_ADDRESS'))" placeholder="store@example.com" inputmode="email" />
                        <x-ui.input label="MAIL_FROM_NAME" name="mail_from_name" required :value="old('mail_from_name', env('MAIL_FROM_NAME'))" placeholder="Jade Store" />
                    </div>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save Changes</button>
                </form>
            </x-ui.card>
        </div>

        <div class="space-y-5">
            <x-ui.card title="Backup & Data" subtitle="Existing POS backup tools remain in the PWA.">
                <div class="space-y-3 text-sm text-stone-600">
                    <p>The POS app includes the <strong>Backup &amp; Data</strong> sheet: export a full backup, export sales/queue CSV files, and import or merge a backup file safely.</p>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3 text-xs text-stone-600">
                        Open the POS and tap the <strong>⇅</strong> (Backup and data) button in the top bar to export or import data.
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('app.pos.index') }}" class="btn btn-primary"><x-ui.icon name="cart" class="h-4 w-4" /> Open POS</a>
                        @can('access_sales')
                            <a href="{{ route('app.pos.held') }}" class="btn btn-secondary"><x-ui.icon name="inbox" class="h-4 w-4" /> Held Sales</a>
                        @endcan
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card title="Quick Links" subtitle="Related system configuration.">
                <div class="space-y-2">
                    @can('access_currencies')
                        <a href="{{ route('currencies.index') }}" class="flex min-h-[48px] items-center justify-between gap-2 rounded-xl border border-stone-200 px-3 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-50">
                            <span class="flex items-center gap-2"><x-ui.icon name="coins" class="h-4 w-4 text-stone-400" /> Currencies</span>
                            <x-ui.icon name="chevron-right" class="h-4 w-4 text-stone-400" />
                        </a>
                    @endcan
                    @can('access_expense_categories')
                        <a href="{{ route('expense-categories.index') }}" class="flex min-h-[48px] items-center justify-between gap-2 rounded-xl border border-stone-200 px-3 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-50">
                            <span class="flex items-center gap-2"><x-ui.icon name="tags" class="h-4 w-4 text-stone-400" /> Expense Categories</span>
                            <x-ui.icon name="chevron-right" class="h-4 w-4 text-stone-400" />
                        </a>
                    @endcan
                    @can('access_units')
                        <a href="{{ route('units.index') }}" class="flex min-h-[48px] items-center justify-between gap-2 rounded-xl border border-stone-200 px-3 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-50">
                            <span class="flex items-center gap-2"><x-ui.icon name="ruler" class="h-4 w-4 text-stone-400" /> Units</span>
                            <x-ui.icon name="chevron-right" class="h-4 w-4 text-stone-400" />
                        </a>
                    @endcan
                    @can('access_user_management')
                        <a href="{{ route('users.index') }}" class="flex min-h-[48px] items-center justify-between gap-2 rounded-xl border border-stone-200 px-3 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-50">
                            <span class="flex items-center gap-2"><x-ui.icon name="users" class="h-4 w-4 text-stone-400" /> Users</span>
                            <x-ui.icon name="chevron-right" class="h-4 w-4 text-stone-400" />
                        </a>
                    @endcan
                </div>
            </x-ui.card>
        </div>
    </div>
@endsection
