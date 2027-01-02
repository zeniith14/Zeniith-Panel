<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Rules\FiscalCode;
use App\Rules\VatNumber;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\Sequences\SequenceCode;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:clients.create'.
        return true;
    }

    public function rules(): array
    {
        return [
            // Vuoto = lo assegna la numerazione dei clienti.
            'code' => [Rule::excludeIf(! app(SequenceGenerator::class)->isEditable('customer')), 'nullable', ...SequenceCode::rules(Customer::class, 'code')],
            'name' => ['required', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:255', new VatNumber],
            'email' => ['nullable', 'email', 'max:255'],
            'fiscal_code' => ['nullable', 'string', 'max:16', new FiscalCode],
            'pec' => ['nullable', 'email', 'max:255'],
            'sdi_code' => ['nullable', 'string', 'size:7', 'alpha_num:ascii'],
            'phone' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:active,suspended,archived'],

            'presence_tracking_enabled' => ['nullable', 'boolean'],
            'security_scan_enabled' => ['nullable', 'boolean'],
            'audit_recipients' => ['nullable', 'string', 'max:500'],
            'report_send_day_default' => ['nullable', 'integer', 'min:1', 'max:28'],
            ...app(CustomerExtensionRegistry::class)->rules(null),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return SequenceCode::messages('code');
    }
}
