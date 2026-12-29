<?php

namespace Modules\IspNetwork\Http\Requests;

use App\Support\SavedSecret;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\IspNetwork\Models\FreeRadiusServer;

class TestFreeRadiusConnectionRequest extends FormRequest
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
        return [
            'server_id' => ['nullable', 'integer', 'exists:freeradius_servers,id'],
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'database' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => SavedSecret::requireWhenMoved($validator, FreeRadiusServer::find($this->integer('server_id')), 'password', ['host', 'port'])];
    }
}
