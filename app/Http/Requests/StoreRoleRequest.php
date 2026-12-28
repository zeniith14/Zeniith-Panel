<?php

namespace App\Http\Requests;

use App\Support\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'root', questo è solo un
        // ulteriore livello di difesa in profondità.
        return $this->user()?->isRoot() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'unique:roles,name'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [Rule::in(PermissionCatalog::allPermissionNames())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Dai un nome all\'azione (es. "Tecnico", "Project Manager").',
            'name.unique' => 'Esiste già un\'azione con questo nome.',
        ];
    }
}
