<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerFolderPermissionsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'grants' => ['sometimes', 'array', 'max:500'],
            'grants.*.type' => ['required', 'in:user,role'],
            'grants.*.id' => ['required', 'integer', 'min:1'],
            'grants.*.level' => ['nullable', 'in:none,view,edit,manage'],
        ];
    }
}
