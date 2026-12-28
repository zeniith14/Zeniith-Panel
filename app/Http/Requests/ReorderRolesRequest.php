<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReorderRolesRequest extends FormRequest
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
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['integer', 'distinct', 'exists:roles,id'],
        ];
    }
}
