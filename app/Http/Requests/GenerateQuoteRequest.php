<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Document;
use App\Support\Sales\LineRules;
use App\Support\Sequences\SequenceCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GenerateQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['lines' => LineRules::withoutBlankRows($this->input('lines'))]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...LineRules::rules(),
            'customer_site_id' => ['required', Rule::exists('customer_sites', 'id')],
            'document_template_id' => ['required', Rule::exists('document_templates', 'id')->where('is_active', true)],
            'document_type' => ['nullable', Rule::in(['quote', 'purchase_order'])],
            // Vuoto = lo assegna la numerazione. Gli ordini di acquisto non ne hanno una.
            'number' => ['nullable', 'exclude_if:document_type,purchase_order', ...SequenceCode::rules(Document::class, 'number')],
            'manual' => ['array'],
            'manual.*' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return SequenceCode::messages('number');
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('customer_site_id')) {
                return;
            }

            /** @var Customer $customer */
            $customer = $this->route('customer');
            $site = CustomerSite::query()->find($this->input('customer_site_id'));

            if ($site !== null && $site->customer_id !== $customer->id) {
                $validator->errors()->add('customer_site_id', 'La sede non appartiene a questo cliente.');
            }
        }];
    }
}
