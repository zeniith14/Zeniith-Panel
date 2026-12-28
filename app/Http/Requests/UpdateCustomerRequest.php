<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:clients.edit'.
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'danea_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique(Customer::class, 'danea_code')->ignore($this->route('customer')),
            ],
            'status' => ['nullable', 'in:active,suspended,archived'],

            'presence_tracking_enabled' => ['nullable', 'boolean'],
            'security_scan_enabled' => ['nullable', 'boolean'],
            'audit_recipients' => ['nullable', 'string', 'max:500'],
            'report_send_day_default' => ['nullable', 'integer', 'min:1', 'max:28'],
        ];
    }
}
