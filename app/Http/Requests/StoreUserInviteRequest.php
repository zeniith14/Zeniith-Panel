<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserInviteRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'root' => ['nullable', 'boolean'],
            'azioni' => ['nullable', 'array'],
            'azioni.*' => ['integer', 'exists:roles,id'],
        ];
    }
}
