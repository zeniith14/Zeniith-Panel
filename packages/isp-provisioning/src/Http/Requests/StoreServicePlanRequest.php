<?php

namespace Modules\IspProvisioning\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServicePlanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'service_type' => ['required', Rule::in(['FTTH', 'FWA', 'STATIC_IP', 'VOIP', 'BACKUP_4G', 'HOSTING'])],
            'bandwidth_down_mbps' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'bandwidth_up_mbps' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'monthly_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
        ];
    }
}
