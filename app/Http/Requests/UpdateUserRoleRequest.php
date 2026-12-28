<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'root'.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'root' => ['nullable', 'boolean'],
            'azioni' => ['nullable', 'array'],
            'azioni.*' => ['integer', 'exists:roles,id'],
        ];
    }
}
