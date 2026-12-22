<?php

namespace Modules\Setting\Http\Controllers;

use Exception;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Setting\Entities\Setting;
use Modules\Setting\Http\Requests\StoreAISettingsRequest;
use Modules\Setting\Http\Requests\StoreInfoSettingsRequest;
use Modules\Setting\Http\Requests\StorePOSSettingsRequest;
use Modules\Setting\Http\Requests\StoreSettingsRequest;
use Modules\Setting\Http\Requests\StoreSmtpSettingsRequest;

class SettingController extends Controller
{
    public function index()
    {
        abort_if(Gate::denies('access_settings'), 403);
        $settings = Setting::firstOrFail();
        $aiEnabled = Setting::aiInsightsEnabled();
        $insights = app(\App\Services\Analytics\BusinessInsightsService::class);
        $aiProvider = $insights->resolveProvider();
        $aiKeyConfigured = $insights->hasConfiguredProviderApiKey();
        $aiModel = config('ai.insights.model');
        $systemInfo = [
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'environment' => app()->environment(),
            'debug' => config('app.debug') ? 'On' : 'Off',
            'timezone' => config('app.timezone'),
            'cache' => (string) config('cache.default'),
            'database' => (string) config('database.default'),
            'mail' => (string) config('mail.default'),
            'storage_link' => is_dir(public_path('storage')) || is_link(public_path('storage')),
        ];

        return view('setting::index', compact('settings', 'aiEnabled', 'aiProvider', 'aiKeyConfigured', 'aiModel', 'systemInfo'));
    }

    public function updateInfo(StoreInfoSettingsRequest $request)
    {
        $setting = Setting::firstOrFail();
        $payload = [
            'company_name' => $request->company_name,
            'company_email' => $request->company_email,
            'company_phone' => $request->company_phone,
            'notification_email' => $request->notification_email,
            'company_address' => $request->company_address,
            'footer_text' => $request->footer_text,
            'updated_by' => auth()->id()
        ];

        if ($request->has('receipt_show_logo')) {
            $payload['receipt_show_logo'] = $request->boolean('receipt_show_logo');
        }

        $logoPath = $setting->site_logo;
        if ($request->boolean('remove_logo')) {
            if (is_string($logoPath) && $logoPath !== '') {
                Storage::disk('public')->delete($logoPath);
            }
            $payload['site_logo'] = null;
            $logoPath = null;
        }

        if ($request->hasFile('site_logo')) {
            $file = $request->file('site_logo');
            $extension = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'png'));
            if (!in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $extension = 'png';
            }
            $newPath = $file->storeAs('logos', 'logo-' . now()->format('Ymd-His') . '-' . Str::random(8) . '.' . $extension, 'public');
            if (is_string($newPath) && $newPath !== '') {
                if (is_string($logoPath) && $logoPath !== '' && $logoPath !== $newPath) {
                    Storage::disk('public')->delete($logoPath);
                }
                $payload['site_logo'] = $newPath;
            }
        }

        $setting->update($payload);

        cache()->forget('settings');
        toast('Company Info Updated!', 'info');

        return redirect()->route('settings.index');
    }

    public function update(StoreSettingsRequest $request)
    {
        Setting::firstOrFail()->update([
            'default_currency_id' => $request->default_currency_id,
            'default_currency_position' => $request->default_currency_position,
            'timezone' => $request->timezone,
        ]);

        cache()->forget('settings');
        toast('General Settings Updated!', 'info');

        return redirect()->route('settings.index');
    }
    public function updatePOS(StorePOSSettingsRequest $request)
    {
        $setting = Setting::firstOrFail();
        $payload = [
            'enable_pos' => $request->enable_pos ?? 0,
            'enable_order_tax' => $request->enable_order_tax ?? 0,
            'enable_order_discount' => $request->enable_order_discount ?? 0,
            'enable_shipping' => $request->enable_shipping ?? 0,
            'pos_redirect_route' => $request->pos_redirect_route,
        ];
        if ($request->has('enable_b2b')) {
            $payload['enable_b2b'] = $request->boolean('enable_b2b');
        }
        if ($request->filled('default_sale_channel')) {
            $payload['default_sale_channel'] = $request->input('default_sale_channel');
        }

        $setting->update($payload);

        cache()->forget('settings');
        toast('POS Settings Updated!', 'info');

        return redirect()->route('settings.index');
    }

    public function updateAI(StoreAISettingsRequest $request)
    {
        Setting::firstOrFail()->update([
            'enable_ai_insights' => $request->boolean('enable_ai_insights') ? 1 : 0,
            'updated_by' => auth()->id(),
        ]);

        cache()->forget('settings');
        toast('AI Settings Updated!', 'info');

        return redirect()->route('settings.index');
    }

    public function updateSmtp(StoreSmtpSettingsRequest $request)
    {
        $toReplace = [
            'MAIL_MAILER=' . env('MAIL_HOST'),
            'MAIL_HOST="' . env('MAIL_HOST') . '"',
            'MAIL_PORT=' . env('MAIL_PORT'),
            'MAIL_FROM_ADDRESS="' . env('MAIL_FROM_ADDRESS') . '"',
            'MAIL_FROM_NAME="' . env('MAIL_FROM_NAME') . '"',
            'MAIL_USERNAME="' . env('MAIL_USERNAME') . '"',
            'MAIL_PASSWORD="' . env('MAIL_PASSWORD') . '"',
            'MAIL_ENCRYPTION="' . env('MAIL_ENCRYPTION') . '"'
        ];

        $replaceWith = [
            'MAIL_MAILER=' . $request->mail_mailer,
            'MAIL_HOST="' . $request->mail_host . '"',
            'MAIL_PORT=' . $request->mail_port,
            'MAIL_FROM_ADDRESS="' . $request->mail_from_address . '"',
            'MAIL_FROM_NAME="' . $request->mail_from_name . '"',
            'MAIL_USERNAME="' . $request->mail_username . '"',
            'MAIL_PASSWORD="' . $request->mail_password . '"',
            'MAIL_ENCRYPTION="' . $request->mail_encryption . '"'
        ];

        try {
            file_put_contents(base_path('.env'), str_replace($toReplace, $replaceWith, file_get_contents(base_path('.env'))));
            Artisan::call('cache:clear');

            toast('Mail Settings Updated!', 'info');
        } catch (Exception $exception) {
            Log::error($exception);
            session()->flash('settings_smtp_message', 'Something Went Wrong!');
        }

        return redirect()->route('settings.index');
    }

    public function clearCache()
    {
        abort_if(Gate::denies('access_settings'), 403);

        Artisan::call('cache:clear');
        toast('Application cache cleared!', 'info');

        return redirect()->to(route('settings.index') . '#settings-system');
    }

    public function clearViews()
    {
        abort_if(Gate::denies('access_settings'), 403);

        Artisan::call('view:clear');
        toast('Compiled views cleared!', 'info');

        return redirect()->to(route('settings.index') . '#settings-system');
    }

    public function createStorageLink()
    {
        abort_if(Gate::denies('access_settings'), 403);

        if (is_dir(public_path('storage')) || is_link(public_path('storage'))) {
            toast('The storage link already exists.', 'info');

            return redirect()->to(route('settings.index') . '#settings-system');
        }

        try {
            Artisan::call('storage:link');
            toast('Storage link created!', 'info');
        } catch (Exception $exception) {
            Log::error($exception);
            toast('Could not create the storage link.', 'error');
        }

        return redirect()->to(route('settings.index') . '#settings-system');
    }

    public function sendTestMail()
    {
        abort_if(Gate::denies('access_settings'), 403);

        $data = request()->validate([
            'recipient' => ['nullable', 'email', 'max:255'],
        ]);

        $recipient = $data['recipient'] ?? auth()->user()?->email;
        if (!$recipient) {
            toast('Enter a recipient email address.', 'error');

            return redirect()->to(route('settings.index') . '#settings-mail');
        }

        try {
            Mail::raw(
                'This is a test email from ' . config('app.name') . '. Your mail settings work.',
                function ($message) use ($recipient) {
                    $message->to($recipient)->subject('Test email - ' . config('app.name'));
                }
            );
            toast('Test email sent to ' . $recipient . '.', 'info');
        } catch (\Throwable $exception) {
            Log::error($exception);
            toast('Test email failed: ' . $exception->getMessage(), 'error');
        }

        return redirect()->to(route('settings.index') . '#settings-mail');
    }
}
