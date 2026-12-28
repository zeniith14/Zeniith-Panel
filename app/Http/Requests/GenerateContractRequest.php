<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateContractRequest extends FormRequest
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
            'document_template_id' => [Rule::requiredIf(fn () => $this->route('document') === null), 'nullable', Rule::exists('document_templates', 'id')->where('is_active', true)],
            'work_order_id' => ['nullable', 'integer', Rule::exists('work_orders', 'id')],
            'source_document_id' => ['nullable', 'integer', Rule::exists('documents', 'id')->where('type', 'quote')],
        ];
    }
}
