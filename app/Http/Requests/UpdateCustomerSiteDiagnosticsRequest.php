<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
}
