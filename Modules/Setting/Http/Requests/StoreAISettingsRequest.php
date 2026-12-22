<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreAISettingsRequest extends FormRequest
{
    public function rules()
    {
        return [
            'enable_ai_insights' => ['required', 'boolean'],
        ];
    }

    public function authorize()
    {
        return Gate::allows('access_settings');
    }
}
