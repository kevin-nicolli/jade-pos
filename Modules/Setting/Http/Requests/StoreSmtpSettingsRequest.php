<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreSmtpSettingsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'mail_mailer'           => ['required', 'string', 'max:50', 'in:smtp,sendmail,log'],
            'mail_host'             => 'required|string|max:255',
            'mail_port'             => 'required|integer|min:1|max:65535',
            'mail_username'         => 'nullable|string|max:255',
            'mail_password'         => 'nullable|string|max:255',
            'mail_encryption'       => ['nullable', 'string', 'max:50', 'in:tls,ssl'],
            'mail_from_address'     => 'nullable|email|max:255',
            'mail_from_name'        => 'required|string|max:255',
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return Gate::allows('access_settings');
    }
}
