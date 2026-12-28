<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVoiceTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            // La sede, se indicata, deve appartenere al cliente.
            'customer_site_id' => [
                'nullable', 'integer',
                Rule::exists('customer_sites', 'id')->where('customer_id', $this->input('customer_id')),
            ],
            'summary' => ['required', 'string', 'max:5000'],
            'transcript' => ['required', 'string', 'max:100000'],
            'general_internet_outage' => ['required', 'boolean'],
            // 'operatore' per le chiamate registrate con un operatore umano
            // (registra-chiamate); assente/altro = assistente vocale AI.
            // Cambia solo il titolo del ticket, nient'altro nel flusso.
            'origin' => ['nullable', 'string', 'max:50'],
        ];
    }
}
