<?php

namespace App\Http\Requests;

use App\Models\CustomerSite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AssociateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', Rule::exists('customers', 'id')],
            'customer_site_id' => ['nullable', Rule::exists('customer_sites', 'id')],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->filled('customer_site_id') || $validator->errors()->has('customer_site_id') || $validator->errors()->has('customer_id')) {
                return;
            }

            $site = CustomerSite::query()->find($this->input('customer_site_id'));
            if ($site !== null && (string) $site->customer_id !== (string) $this->input('customer_id')) {
                $validator->errors()->add('customer_site_id', 'La sede non appartiene al cliente selezionato.');
            }
        }];
    }
}
