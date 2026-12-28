<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EmailDocumentVersionRequest extends FormRequest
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
            'to' => ['required', 'email', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
