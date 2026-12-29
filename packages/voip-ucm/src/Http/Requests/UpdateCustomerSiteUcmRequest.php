<?php

namespace Modules\VoipUcm\Http\Requests;

use App\Support\SavedSecret;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCustomerSiteUcmRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:clients.edit'.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Tutti facoltativi: una sede senza centralino UCM deve poter
            // restare senza nessuno di questi parametri (CustomerSite::
            // hasUcmIntegration()).
            'ucm_url' => ['nullable', 'string', 'max:255'],
            'ucm_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'ucm_api_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'ucm_username' => ['nullable', 'string', 'max:255'],
            'ucm_password' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => SavedSecret::requireWhenMoved($validator, $this->route('site'), 'ucm_password', ['ucm_url', 'ucm_port', 'ucm_api_port'])];
    }
}
