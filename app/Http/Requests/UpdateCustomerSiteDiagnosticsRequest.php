<?php

namespace App\Http\Requests;

use App\Support\SavedSecret;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCustomerSiteDiagnosticsRequest extends FormRequest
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
            // Tutti facoltativi: una sede "base" (solo indirizzo) deve poter
            // restare senza nessuno di questi parametri.
            'zabbix_url' => ['nullable', 'string', 'max:255'],
            'zabbix_auth_token' => ['nullable', 'string', 'max:1000'],
            'zabbix_host_group' => ['nullable', 'string', 'max:255'],
            'radius_username' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => SavedSecret::requireWhenMoved($validator, $this->route('site'), 'zabbix_auth_token', ['zabbix_url'])];
    }
}
