<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'root'.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('teams', 'name')->ignore($this->route('team'))],
            'leader_id' => ['nullable', 'integer', 'exists:users,id'],
            'members' => ['nullable', 'array'],
            'members.*' => ['integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Scrivi il nome della squadra.',
            'name.unique' => 'Esiste già una squadra con questo nome.',
        ];
    }
}
