<?php

namespace Modules\IspNetwork\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSubnetPoolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'network_kit_id' => ['nullable', 'integer', 'exists:network_kits,id'],
            'network_access_server_id' => ['nullable', 'integer', 'exists:network_access_servers,id'],
        ];
    }
}
