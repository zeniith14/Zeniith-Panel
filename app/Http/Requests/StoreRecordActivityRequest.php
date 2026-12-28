<?php

namespace App\Http\Requests;

use App\Models\RecordActivity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRecordActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:clients.notes'.
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(RecordActivity::TYPES))],
            'summary' => ['required', 'string', 'max:255'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'summary.required' => 'Scrivi cosa c\'è da fare.',
            'summary.max' => 'Il testo può avere al massimo 255 caratteri.',
            'due_date.*' => 'Scegli una scadenza valida.',
            'assigned_to_id.exists' => 'Questo utente non esiste più. Scegline un altro.',
        ];
    }
}
