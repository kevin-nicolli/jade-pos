@php
    use Modules\Currency\Entities\Currency;
    $currencyList = Currency::all();
    $selectedCurrencyId = old('default_currency_id', $settings->default_currency_id);
    $previewCurrency = $currencyList->firstWhere('id', $selectedCurrencyId) ?? $currencyList->first();
    $selectedPosition = old('default_currency_position', $settings->default_currency_position) ?: 'prefix';
    $currencyPreviewNumber = number_format(1234.56, 2, $previewCurrency->decimal_separator ?? '.', $previewCurrency->thousand_separator ?? ',');
    $currencyPreview = $selectedPosition === 'suffix'
        ? $currencyPreviewNumber . ($previewCurrency->symbol ?? '₱')
        : ($previewCurrency->symbol ?? '₱') . $currencyPreviewNumber;
    $currencyPayload = $currencyList->mapWithKeys(fn ($currency) => [(string) $currency->id => [
        'symbol' => $currency->symbol,
        'thousands' => $currency->thousand_separator,
        'decimal' => $currency->decimal_separator,
    ]])->all();
    $currencyOptions = $currencyList->map(fn ($currency) => [
        'value' => $currency->id,
        'label' => $currency->currency_name,
        'subtitle' => $currency->code . ' · ' . $currency->symbol,
    ])->all();
    $timezones = [
        'Asia/Manila' => 'Asia/Manila (Philippine Time)',
        'Asia/Singapore' => 'Asia/Singapore',
        'Asia/Tokyo' => 'Asia/Tokyo',
        'Asia/Kolkata' => 'Asia/Kolkata',
        'Australia/Sydney' => 'Australia/Sydney',
        'Europe/London' => 'Europe/London',
        'America/New_York' => 'America/New_York',
        'America/Los_Angeles' => 'America/Los_Angeles',
        'UTC' => 'UTC',
    ];
    $selectedTimezone = old('timezone', $settings->timezone ?: 'Asia/Manila');
    if (!array_key_exists($selectedTimezone, $timezones)) {
        $timezones[$selectedTimezone] = $selectedTimezone;
    }
@endphp
@extends('layouts.app')

@section('title', 'Edit Settings')

@section('breadcrumb')
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
        <li class="breadcrumb-item active">Settings</li>
    </ol>
@endsection

@section('content')
    <nav aria-label="Settings sections" class="mb-4 flex flex-wrap gap-2">
        <a href="#settings-general" class="btn btn-sm btn-secondary">General</a>
        <a href="#settings-pos" class="btn btn-sm btn-secondary">POS</a>
        <a href="#settings-ai" class="btn btn-sm btn-secondary">AI</a>
        <a href="#settings-company" class="btn btn-sm btn-secondary">Company</a>
        <a href="#settings-mail" class="btn btn-sm btn-secondary">Mail</a>
        <a href="#settings-system" class="btn btn-sm btn-secondary">System</a>
    </nav>
    <div class="grid gap-5 xl:grid-cols-3">
        <div class="space-y-5 xl:col-span-2">
            <x-ui.card id="settings-general" class="scroll-mt-24" title="General Settings" subtitle="Default currency used across the backoffice and POS.">
                <form action="{{ route('settings.update') }}" method="POST" class="space-y-4" data-guard-unsaved data-currency-settings-form data-currencies="{{ json_encode($currencyPayload) }}">
                    @csrf
                    @method('patch')
                    <div class="admin-form-grid">
                        <x-ui.combobox label="Default Currency" name="default_currency_id" required placeholder="Select currency" search-placeholder="Search currencies…" empty-text="No currencies found" :options="$currencyOptions" :selected="$settings->default_currency_id" />
                        <x-ui.select label="Default Currency Position" name="default_currency_position" required :placeholder="null" :selected="$settings->default_currency_position">
                            <option value="prefix" @selected(old('default_currency_position', $settings->default_currency_position) === 'prefix')>Prefix (before amount)</option>
                            <option value="suffix" @selected(old('default_currency_position', $settings->default_currency_position) === 'suffix')>Suffix (after amount)</option>
                        </x-ui.select>
                    </div>
                    <x-ui.select label="Timezone" name="timezone" required :selected="$selectedTimezone" hint="Used for dates, times, reports and new sale records.">
                        @foreach($timezones as $tzValue => $tzLabel)
                            <option value="{{ $tzValue }}" @selected($selectedTimezone === $tzValue)>{{ $tzLabel }}</option>
                        @endforeach
                    </x-ui.select>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 px-3 py-2.5">
                        <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">Sample amount</p>
                        <p class="mt-0.5 text-lg font-bold text-stone-900 tabular-nums" data-currency-preview>{{ $currencyPreview }}</p>
                    </div>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save Changes</button>
                </form>
            </x-ui.card>

            <x-ui.card id="settings-pos" class="scroll-mt-24" title="POS Settings" subtitle="Enable checkout and choose what happens after a POS sale.">
                <form action="{{ route('settings.pos.update') }}" method="POST" class="space-y-4" data-guard-unsaved>
                    @csrf
                    @method('patch')
                    <div class="space-y-3">
                        <x-ui.toggle label="Enable POS" name="enable_pos" :checked="old('enable_pos', $settings->enable_pos) == 1" hint="Show the POS button and allow POS checkout." />
                        <x-ui.toggle label="Enable B2B Wholesale" name="enable_b2b" :checked="old('enable_b2b', $settings->enable_b2b ?? true) == 1" hint="Offer the optional B2B channel in POS and sales. B2C stays the default." />
                        <x-ui.toggle label="Enable Order Tax" name="enable_order_tax" :checked="old('enable_order_tax', $settings->enable_order_tax) == 1" hint="Show tax fields on sale and purchase forms." />
                        <x-ui.toggle label="Enable Order Discount" name="enable_order_discount" :checked="old('enable_order_discount', $settings->enable_order_discount) == 1" hint="Show order discount fields on sale and purchase forms." />
                        <x-ui.toggle label="Enable Shipping" name="enable_shipping" :checked="old('enable_shipping', $settings->enable_shipping) == 1" hint="Show shipping fields and the Shipped status option." />
                    </div>
                    <x-ui.select label="Default Sale Channel" name="default_sale_channel" :selected="old('default_sale_channel', $settings->default_sale_channel ?? 'b2c')" hint="Channel selected by default on new POS sales.">
                        <option value="b2c" @selected(old('default_sale_channel', $settings->default_sale_channel ?? 'b2c') === 'b2c')>B2C — Retail (default)</option>
                        <option value="b2b" @selected(old('default_sale_channel', $settings->default_sale_channel ?? 'b2c') === 'b2b')>B2B — Wholesale</option>
                    </x-ui.select>
                    <x-ui.select label="POS Success Redirect Route" name="pos_redirect_route" required :selected="$settings->pos_redirect_route" hint="What appears after a successful POS checkout.">
                        <option value="sale_index" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'sale_index')>Sale list</option>
                        <option value="sale_details" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'sale_details')>Sale details page</option>
                        <option value="sale_invoice" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'sale_invoice')>Sale receipt</option>
                        <option value="sale_invoice_full" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'sale_invoice_full')>Full-page receipt</option>
                        <option value="pos_index" @selected(old('pos_redirect_route', $settings->pos_redirect_route) === 'pos_index')>Back to POS</option>
                    </x-ui.select>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save Changes</button>
                </form>
            </x-ui.card>

            <x-ui.card id="settings-ai" class="scroll-mt-24" title="AI Insights" subtitle="Choose whether dashboard and report insights use AI or rule-based analysis.">
                <form action="{{ route('settings.ai.update') }}" method="POST" class="space-y-4" data-guard-unsaved>
                    @csrf
                    @method('patch')
                    <x-ui.toggle label="Enable AI Insights" name="enable_ai_insights" :checked="old('enable_ai_insights', $aiEnabled ? 1 : 0) == 1" hint="On: AI writes the summary, recommendations, and Ask AI answers. Off: rule-based analysis." />
                    <div class="rounded-xl border px-3 py-3 text-sm {{ $aiEnabled ? ($aiKeyConfigured ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-800') : 'border-stone-200 bg-stone-50 text-stone-600' }}">
                        @if ($aiEnabled && $aiKeyConfigured)
                            <p class="font-semibold">AI is on and ready.</p>
                            <p class="mt-0.5 text-xs">Provider: {{ ucfirst($aiProvider) }}{{ $aiModel ? ' · Model: ' . $aiModel : '' }}</p>
                        @elseif ($aiEnabled)
                            <p class="font-semibold">AI is on, but no API key is set.</p>
                            <p class="mt-0.5 text-xs">The app shows rule-based results until you add the {{ $aiProvider }} API key in .env.</p>
                        @else
                            <p class="font-semibold">AI is off.</p>
                            <p class="mt-0.5 text-xs">The dashboard and reports show rule-based results. Turn AI on to use the AI summary, recommendations, and Ask AI.</p>
                        @endif
                    </div>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save AI Settings</button>
                </form>
            </x-ui.card>

            <x-ui.card id="settings-company" class="scroll-mt-24" title="Company Information" subtitle="Shown on invoices, receipts and reports.">
                <form action="{{ route('settings.info.update') }}" method="POST" enctype="multipart/form-data" class="space-y-4" data-guard-unsaved data-company-preview-form>
                    @csrf
                    @method('patch')
                    @php $currentLogo = brand_logo_url($settings->site_logo); @endphp
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3.5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <div class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-stone-200 bg-white">
                                <img src="{{ $currentLogo ?: '' }}" alt="Current store logo" class="h-full w-full object-contain p-1.5 {{ $currentLogo ? '' : 'hidden' }}" data-logo-preview>
                                <span class="grid h-full w-full place-items-center text-stone-400 {{ $currentLogo ? 'hidden' : '' }}" data-logo-placeholder><x-ui.icon name="store" class="h-7 w-7" /></span>
                            </div>
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <label for="site_logo" class="block text-sm font-semibold text-stone-700">Store logo</label>
                                <input id="site_logo" name="site_logo" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full cursor-pointer rounded-xl border border-stone-300 bg-white text-xs text-stone-600 file:mr-3 file:cursor-pointer file:border-0 file:bg-emerald-600 file:px-3 file:py-2.5 file:text-xs file:font-semibold file:text-white hover:file:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500/30" data-logo-input />
                                <p class="text-xs text-stone-500">PNG, JPG or WebP, up to 1 MB. This logo shows in the sidebar, sign-in page, browser tab, POS header and receipts.</p>
                                @if($currentLogo)
                                    <label class="inline-flex items-center gap-2 text-xs font-medium text-stone-600">
                                        <input type="checkbox" name="remove_logo" value="1" class="h-4 w-4 rounded border-stone-300 text-emerald-600 focus:ring-emerald-500" /> Remove current logo
                                    </label>
                                @endif
                                @error('site_logo')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>
                    <div class="admin-form-grid-3">
                        <x-ui.input label="Company Name" name="company_name" required :value="$settings->company_name" placeholder="Jade Store" data-preview-field="company_name" enterkeyhint="next" />
                        <x-ui.input label="Company Email" name="company_email" type="email" required :value="$settings->company_email" placeholder="store@example.com" inputmode="email" data-preview-field="company_email" data-email-normalize enterkeyhint="next" />
                        <x-ui.input label="Company Phone" name="company_phone" type="tel" required :value="$settings->company_phone" placeholder="Contact number" inputmode="tel" data-preview-field="company_phone" enterkeyhint="next" />
                    </div>
                    <x-ui.input label="Notification Email" name="notification_email" type="email" required :value="$settings->notification_email" placeholder="alerts@example.com" inputmode="email" data-preview-field="notification_email" data-email-normalize hint="Receives new order and stock alerts." />
                    <x-ui.textarea label="Company Address" name="company_address" rows="2" required :value="$settings->company_address" placeholder="Store address" data-preview-field="company_address" />
                    <x-ui.input label="Receipt Footer Text" name="footer_text" :value="$settings->footer_text" placeholder="Thank you for shopping with us!" maxlength="255" hint="Shown at the bottom of receipts and printed documents." />
                    <x-ui.toggle label="Show Logo on Receipts and Invoices" name="receipt_show_logo" :checked="old('receipt_show_logo', $settings->receipt_show_logo ?? true) == 1" hint="Off: printed receipts and invoices show the company name instead of the logo. The POS header still shows the logo." />
                    <div class="rounded-xl border border-stone-200 bg-stone-50 px-3 py-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-stone-500">Receipt header preview</p>
                        <div class="mt-1 space-y-0.5 text-sm text-stone-800">
                            <p class="font-bold text-stone-900" data-company-preview="company_name">{{ $settings->company_name }}</p>
                            <p class="whitespace-pre-line" data-company-preview="company_address">{{ $settings->company_address }}</p>
                            <p><span data-company-preview="company_phone">{{ $settings->company_phone }}</span> · <span data-company-preview="company_email">{{ $settings->company_email }}</span></p>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save Changes</button>
                </form>
            </x-ui.card>

            @if (session()->has('settings_smtp_message'))
                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800" role="alert">{{ session('settings_smtp_message') }}</div>
            @endif
            <x-ui.card id="settings-mail" class="scroll-mt-24" title="Mail Settings" subtitle="SMTP settings used for quotation and notification emails.">
                <form action="{{ route('settings.smtp.update') }}" method="POST" class="space-y-4" data-guard-unsaved>
                    @csrf
                    @method('patch')
                    <div class="space-y-3">
                        <h3 class="text-sm font-bold text-stone-800">Server settings</h3>
                        <div class="admin-form-grid-3">
                            <x-ui.input label="Mail Mailer" name="mail_mailer" required :value="old('mail_mailer', env('MAIL_MAILER'))" placeholder="smtp" list="mail_mailer_options" hint="MAIL_MAILER · Common values: smtp, sendmail, log." autocomplete="off" />
                            <x-ui.input label="SMTP Host" name="mail_host" required :value="old('mail_host', env('MAIL_HOST'))" placeholder="smtp.example.com" hint="MAIL_HOST" autocomplete="off" />
                            <x-ui.input label="SMTP Port" name="mail_port" type="number" required :value="old('mail_port', env('MAIL_PORT'))" placeholder="587" inputmode="numeric" hint="MAIL_PORT · Usually 587 for TLS or 465 for SSL." />
                        </div>
                        <datalist id="mail_mailer_options">
                            <option value="smtp"></option>
                            <option value="sendmail"></option>
                            <option value="log"></option>
                        </datalist>
                        <div class="admin-form-grid-3">
                            <x-ui.input label="SMTP Username" name="mail_username" :value="old('mail_username', env('MAIL_USERNAME'))" autocomplete="off" hint="MAIL_USERNAME" />
                            <div class="space-y-1.5">
                                <label for="field-mail-password" class="block text-sm font-semibold text-stone-700">SMTP Password</label>
                                <div class="relative">
                                    <input id="field-mail-password" type="password" name="mail_password" value="{{ old('mail_password', env('MAIL_PASSWORD')) }}" autocomplete="new-password" class="w-full min-h-[48px] rounded-xl border border-stone-300 bg-white px-3 py-2 pr-10 text-sm text-stone-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-100">
                                    <button type="button" data-password-toggle data-target="field-mail-password" class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-r-xl text-stone-500 hover:text-stone-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500" aria-label="Show password" aria-pressed="false">
                                        <x-ui.icon name="eye" class="h-5 w-5" data-password-icon="show" />
                                        <x-ui.icon name="eye-off" class="hidden h-5 w-5" data-password-icon="hide" />
                                    </button>
                                </div>
                                <p class="text-xs text-stone-500">MAIL_PASSWORD</p>
                                @error('mail_password')<p class="text-xs font-medium text-red-600">{{ $message }}</p>@enderror
                            </div>
                            <x-ui.select label="Encryption" name="mail_encryption" placeholder="None" :selected="old('mail_encryption', env('MAIL_ENCRYPTION'))" hint="MAIL_ENCRYPTION">
                                <option value="tls" @selected(old('mail_encryption', env('MAIL_ENCRYPTION')) === 'tls')>TLS</option>
                                <option value="ssl" @selected(old('mail_encryption', env('MAIL_ENCRYPTION')) === 'ssl')>SSL</option>
                            </x-ui.select>
                        </div>
                    </div>
                    <div class="space-y-3 border-t border-stone-200 pt-4">
                        <h3 class="text-sm font-bold text-stone-800">Sender settings</h3>
                        <div class="admin-form-grid">
                            <x-ui.input label="From Email Address" name="mail_from_address" type="email" :value="old('mail_from_address', env('MAIL_FROM_ADDRESS'))" placeholder="store@example.com" inputmode="email" hint="MAIL_FROM_ADDRESS" data-email-normalize />
                            <x-ui.input label="From Name" name="mail_from_name" required :value="old('mail_from_name', env('MAIL_FROM_NAME'))" placeholder="Jade Store" hint="MAIL_FROM_NAME" />
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-full sm:w-auto"><x-ui.icon name="check" class="h-4 w-4" /> Save Changes</button>
                </form>
                <div class="border-t border-stone-200 pt-4">
                    <form action="{{ route('settings.mail.test') }}" method="POST" class="flex flex-col gap-2 sm:flex-row sm:items-start">
                        @csrf
                        <div class="flex-1">
                            <x-ui.input label="Send Test Email" name="recipient" type="email" :value="old('recipient', auth()->user()->email ?? '')" placeholder="you@example.com" inputmode="email" hint="Send a test message with the saved mail settings." />
                        </div>
                        <button type="submit" class="btn btn-secondary min-h-[48px] sm:mt-7"><x-ui.icon name="inbox" class="h-4 w-4" /> Send Test</button>
                    </form>
                </div>
            </x-ui.card>

            <x-ui.card id="settings-system" class="scroll-mt-24" title="System and Maintenance" subtitle="Server details and safe maintenance controls.">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Laravel</div>
                        <div class="mt-0.5 text-sm font-bold text-stone-900">{{ $systemInfo['laravel'] }}</div>
                    </div>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">PHP</div>
                        <div class="mt-0.5 text-sm font-bold text-stone-900">{{ $systemInfo['php'] }}</div>
                    </div>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Environment</div>
                        <div class="mt-0.5 text-sm font-bold text-stone-900">{{ ucfirst($systemInfo['environment']) }} · Debug {{ $systemInfo['debug'] }}</div>
                    </div>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Timezone</div>
                        <div class="mt-0.5 truncate text-sm font-bold text-stone-900">{{ $systemInfo['timezone'] }}</div>
                    </div>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Database</div>
                        <div class="mt-0.5 text-sm font-bold text-stone-900">{{ $systemInfo['database'] }}</div>
                    </div>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Cache</div>
                        <div class="mt-0.5 text-sm font-bold text-stone-900">{{ $systemInfo['cache'] }}</div>
                    </div>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Mailer</div>
                        <div class="mt-0.5 text-sm font-bold text-stone-900">{{ $systemInfo['mail'] }}</div>
                    </div>
                    <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Storage Link</div>
                        <div class="mt-0.5 text-sm font-bold {{ $systemInfo['storage_link'] ? 'text-emerald-700' : 'text-amber-700' }}">{{ $systemInfo['storage_link'] ? 'Ready' : 'Missing' }}</div>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <form action="{{ route('settings.system.clear-cache') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-secondary"><x-ui.icon name="refresh" class="h-4 w-4" /> Clear Cache</button>
                    </form>
                    <form action="{{ route('settings.system.clear-views') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-secondary"><x-ui.icon name="refresh" class="h-4 w-4" /> Clear Compiled Views</button>
                    </form>
                    @if(!$systemInfo['storage_link'])
                        <form action="{{ route('settings.system.storage-link') }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-primary">Create Storage Link</button>
                        </form>
                    @endif
                    @if(!app()->environment('production') || auth()->user()?->hasRole('Super Admin'))
                        <button type="button" id="clear-offline-sync-cache" class="btn btn-secondary"><x-ui.icon name="refresh" class="h-4 w-4" /> Clear Offline Sales Queue</button>
                    @endif
                </div>
                @if(!app()->environment('production') || auth()->user()?->hasRole('Super Admin'))
                    <p class="mt-3 text-xs text-stone-500">Clears the browser's queued offline sales and sync queue in Dexie.js without removing cached products, settings, or customers.</p>
                    <script>
                        document.getElementById('clear-offline-sync-cache')?.addEventListener('click', async (event) => {
                            event.preventDefault();
                            if (!window.confirm('Clear this browser\'s offline sales and sync queue? Queued sales will not be uploaded again.')) return;
                            const request = indexedDB.open('jade_pos_db');
                            request.onerror = () => window.alert('Could not open offline storage.');
                            request.onsuccess = () => {
                                const idb = request.result;
                                const stores = Array.from(idb.objectStoreNames).filter((name) => name === 'sales' || name === 'sync_queue');
                                if (stores.length === 0) {
                                    idb.close();
                                    window.alert('Offline sales queue cleared.');
                                    return;
                                }
                                const tx = idb.transaction(stores, 'readwrite');
                                stores.forEach((name) => tx.objectStore(name).clear());
                                tx.oncomplete = () => { idb.close(); window.alert('Offline sales queue cleared.'); };
                                tx.onerror = () => { idb.close(); window.alert('Could not clear offline storage.'); };
                            };
                        });
                    </script>
                @endif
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
