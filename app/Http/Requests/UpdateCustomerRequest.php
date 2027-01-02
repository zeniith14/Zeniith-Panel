<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Rules\FiscalCode;
use App\Rules\VatNumber;
use App\Support\CustomerExtensions\CustomerExtensionRegistry;
use App\Support\Sequences\SequenceCode;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Contracts\Validation\ValidationRule;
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
            // Vuoto = lo assegna la numerazione, o resta quello di prima.
            'code' => [Rule::excludeIf(! app(SequenceGenerator::class)->isEditable('customer')), 'nullable', ...SequenceCode::rules(Customer::class, 'code', $this->route('customer'))],
            'name' => ['required', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:255', ...$this->unlessUnchanged('vat_number', new VatNumber)],
            'email' => ['nullable', 'email', 'max:255'],
            'fiscal_code' => ['nullable', 'string', 'max:16', ...$this->unlessUnchanged('fiscal_code', new FiscalCode)],
            'pec' => ['nullable', 'email', 'max:255'],
            'sdi_code' => ['nullable', 'string', 'size:7', 'alpha_num:ascii'],
            'phone' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:active,suspended,archived'],

            'presence_tracking_enabled' => ['nullable', 'boolean'],
            'security_scan_enabled' => ['nullable', 'boolean'],
            'audit_recipients' => ['nullable', 'string', 'max:500'],
            'report_send_day_default' => ['nullable', 'integer', 'min:1', 'max:28'],
            ...app(CustomerExtensionRegistry::class)->rules($this->route('customer')),
        ];
    }

    /** @return list<ValidationRule> */
    private function unlessUnchanged(string $field, ValidationRule $rule): array
    {
        return (string) $this->input($field) === (string) $this->route('customer')->{$field} ? [] : [$rule];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return SequenceCode::messages('code');
    }
}
