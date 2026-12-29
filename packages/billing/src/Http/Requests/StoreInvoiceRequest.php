<?php

namespace Modules\Billing\Http\Requests;

use App\Support\Sales\LineRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreInvoiceRequest extends FormRequest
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
     * L'importo non si scrive: è il totale delle righe con l'IVA.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'exists:customers,id'],
            'description' => ['required', 'string', 'max:255'],
            ...LineRules::rules(),
            'lines' => ['required', 'array', 'max:200'],
            'due_date' => ['nullable', 'date'],
        ];
    }
}
