<?php

namespace Modules\IspNetwork\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveFreeRadiusServerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:freeradius_settings.edit'.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $serverId = $this->integer('server_id') ?: null;

        return [
            'server_id' => ['nullable', 'integer', 'exists:freeradius_servers,id'],
            // Il nome si compila solo in modifica: per un server nuovo viene
            // assegnato automaticamente dal controller (vedi nextDefaultName()).
            'name' => $serverId
                ? ['required', 'string', 'max:100', Rule::unique('freeradius_servers', 'name')->ignore($serverId)]
                : ['nullable'],
            'enabled' => ['nullable', 'boolean'],
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['nullable', 'integer', 'between:1,65535'],
            'database' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
