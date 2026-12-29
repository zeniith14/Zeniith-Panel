<?php

namespace App\Http\Requests;

use App\Models\TaxRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il permesso tax_rates.edit.
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $isZero = (float) $this->input('rate') === 0.0;

        return [
            'name' => ['required', 'string', 'max:80'],
            'rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'natura' => [$isZero ? 'required' : 'prohibited', 'nullable', Rule::in(TaxRate::NATURE)],
            'esigibilita' => ['required', Rule::in(array_keys(TaxRate::ESIGIBILITA))],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'natura.required' => 'Con aliquota zero serve la natura.',
            'natura.prohibited' => 'La natura si indica solo con aliquota zero.',
        ];
    }
}
