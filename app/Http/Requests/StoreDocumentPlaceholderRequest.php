<?php

namespace App\Http\Requests;

use App\Enums\PlaceholderCategory;
use App\Models\DocumentPlaceholder;
use App\Services\Documents\SafeFormulaEvaluator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class StoreDocumentPlaceholderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('source') && $this->filled('key')) {
            $this->merge(['source' => $this->input('key')]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var DocumentPlaceholder|null $placeholder */
        $placeholder = $this->route('placeholder');

        return [
            'key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', Rule::unique('document_placeholders', 'key')->ignore($placeholder?->id)],
            'category' => ['required', Rule::enum(PlaceholderCategory::class)],
            'label' => ['required', 'string', 'max:255'],
            'source' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/i'],
            'default_value' => ['nullable', 'string', 'max:255'],
            'calc_formula' => ['nullable', 'string', 'max:500'],
            'is_required' => ['sometimes', 'boolean'],
            'is_manual' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $formula = $this->input('calc_formula');
            if (! is_string($formula) || trim($formula) === '' || $validator->errors()->has('calc_formula')) {
                return;
            }

            try {
                app(SafeFormulaEvaluator::class)->validateSyntax($formula);
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('calc_formula', $e->getMessage());
            }

            if (in_array($this->input('key'), (new SafeFormulaEvaluator)->referencedKeys($formula), true)) {
                $validator->errors()->add('calc_formula', 'La formula non può referenziare se stessa.');
            }
        }];
    }
}
