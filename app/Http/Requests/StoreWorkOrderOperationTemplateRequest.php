<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreWorkOrderOperationTemplateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isRoot() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'physical_tests' => ['nullable', 'array'],
            'physical_tests.*' => ['string', 'max:255'],
            'functional_tests' => ['nullable', 'array'],
            'functional_tests.*' => ['string', 'max:255'],
            'requires_customer_confirmation' => ['boolean'],
            'is_active' => ['boolean'],
            'materials' => ['array'],
            'materials.*.name' => ['required', 'string', 'max:120'],
            'materials.*.quantity' => ['nullable', 'string', 'max:80'],
            'materials.*.is_required' => ['boolean'],
        ];
    }
}
