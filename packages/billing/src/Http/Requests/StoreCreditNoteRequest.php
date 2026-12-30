<?php

namespace Modules\Billing\Http\Requests;

use App\Support\Sales\LineRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Billing\Models\BillingSetting;

class StoreCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['lines' => LineRules::withoutBlankRows($this->input('lines'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $lineRules = LineRules::rules();
        // Per le note di credito accettiamo prezzi unitari positivi o negativi (poi normalizzati a negativi).
        $lineRules['lines.*.unit_price'] = ['required_without:lines.*.catalog_item_id', 'nullable', 'numeric', 'decimal:0,8', 'between:-'.LineRules::MAX_PRICE.','.LineRules::MAX_PRICE];

        return [
            'description' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'payment_method_code' => ['nullable', Rule::in(array_keys(BillingSetting::PAYMENT_METHODS))],
            'issue_now' => ['nullable', 'boolean'],
            ...$lineRules,
            'lines' => ['required', 'array', 'max:200'],
        ];
    }
}
