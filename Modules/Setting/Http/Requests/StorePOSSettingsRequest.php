<?php

namespace Modules\Setting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StorePOSSettingsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'enable_pos' => 'required|boolean',
            'enable_b2b' => 'nullable|boolean',
            'default_sale_channel' => ['nullable', 'string', 'in:b2c,b2b'],
            'enable_order_tax' => 'required|boolean',
            'enable_order_discount' => 'required|boolean',
            'enable_shipping' => 'required|boolean',
            'pos_redirect_route' => ['required', 'string', 'max:255', 'in:pos_index,sale_index,sale_details,sale_invoice,sale_invoice_full'],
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
