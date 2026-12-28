<?php

namespace App\Http\Requests;

use App\Models\ContractSection;
use App\Services\Documents\PlaceholderRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreContractSectionRequest extends FormRequest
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
        /** @var ContractSection|null $section */
        $section = $this->route('section');

        return [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('contract_sections', 'slug')->ignore($section?->id)],
            'body' => ['required', 'string', 'max:200000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('body')) {
                return;
            }

            $unknown = app(PlaceholderRenderer::class)->unknownTags((string) $this->input('body'));
            if ($unknown !== []) {
                $validator->errors()->add('body', 'Placeholder sconosciuti: '.implode(', ', $unknown));
            }
        }];
    }
}
