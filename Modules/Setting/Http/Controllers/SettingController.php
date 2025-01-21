<?php

namespace Modules\Setting\Http\Controllers;

use Exception;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Modules\Setting\Entities\Setting;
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

        return view('setting::index', compact('settings'));
    }

    public function updateInfo(StoreInfoSettingsRequest $request)
    {
        Setting::firstOrFail()->update([
            'company_name' => $request->company_name,
            'company_email' => $request->company_email,
            'company_phone' => $request->company_phone,
            'notification_email' => $request->notification_email,
            'company_address' => $request->company_address,
            'updated_by' => auth()->id()
        ]);

        cache()->forget('settings');
        toast('Company Info Updated!', 'info');

        return redirect()->route('settings.index');
    }

    public function update(StoreSettingsRequest $request)
    {
        Setting::firstOrFail()->update([
            'default_currency_id' => $request->default_currency_id,
            'default_currency_position' => $request->default_currency_position,
        ]);

        cache()->forget('settings');
        toast('General Settings Updated!', 'info');

        return redirect()->route('settings.index');
    }
    public function updatePOS(StorePOSSettingsRequest $request)
    {
        Setting::firstOrFail()->update([
            'enable_pos' => $request->enable_pos ?? 0,
            'enable_order_tax' => $request->enable_order_tax ?? 0,
            'enable_order_discount' => $request->enable_order_discount ?? 0,
            'enable_shipping' => $request->enable_shipping ?? 0,
            'pos_redirect_route' => $request->pos_redirect_route,
        ]);

        cache()->forget('settings');
        toast('POS Settings Updated!', 'info');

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
}
