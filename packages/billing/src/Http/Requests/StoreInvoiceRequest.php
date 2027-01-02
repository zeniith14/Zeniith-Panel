<?php

namespace Modules\Billing\Http\Requests;

use App\Support\Sales\LineRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Billing\Models\BillingSetting;
use Modules\Billing\Models\Invoice;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $installments = array_values(array_filter(
            is_array($this->input('installments')) ? $this->input('installments') : [],
            fn (mixed $row): bool => is_array($row) && filled($row['due_date'] ?? null) && filled($row['amount'] ?? null),
        ));

        $this->merge([
            'lines' => LineRules::withoutBlankRows($this->input('lines')),
            'installments' => $installments,
        ]);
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
            'document_type' => ['nullable', Rule::in([Invoice::TYPE_INVOICE, Invoice::TYPE_CREDIT_NOTE])],
            'description' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'payment_method_code' => ['nullable', Rule::in(array_keys(BillingSetting::PAYMENT_METHODS))],
            ...LineRules::rules(),
            'lines' => ['required', 'array', 'max:200'],
            'due_date' => ['nullable', 'date'],
            'installments' => ['array', 'max:24'],
            'installments.*.due_date' => ['required', 'date'],
            'installments.*.amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'installments.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['lines.required' => 'Aggiungi almeno una riga, con descrizione e prezzo.'];
    }
}
