<?php

namespace Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Billing\Models\BillingSetting;

class UpdateBillingSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:160'],
            'vat_number' => ['required', 'string', 'max:20'],
            'fiscal_code' => ['nullable', 'string', 'max:20'],
            'tax_regime' => ['required', Rule::in(array_keys(BillingSetting::TAX_REGIMES))],
            'address' => ['required', 'string', 'max:160'],
            'postal_code' => ['required', 'string', 'max:10'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'size:2'],
            'country' => ['required', 'string', 'size:2'],
            'email' => ['nullable', 'email', 'max:160'],
            'pec' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'iban' => ['nullable', 'string', 'max:34'],
            'bank_name' => ['nullable', 'string', 'max:160'],
            'default_payment_terms_days' => ['required', 'integer', 'between:0,365'],
            'default_payment_method' => ['required', Rule::in(array_keys(BillingSetting::PAYMENT_METHODS))],
            'footer_notes' => ['nullable', 'string', 'max:2000'],
            'sdi_transmitter_country' => ['required', 'string', 'size:2'],
            'sdi_transmitter_code' => ['nullable', 'string', 'max:28'],
        ];
    }
}
