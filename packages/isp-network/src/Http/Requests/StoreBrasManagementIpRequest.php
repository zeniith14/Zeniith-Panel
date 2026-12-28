<?php

namespace Modules\IspNetwork\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBrasManagementIpRequest extends FormRequest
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
            'label' => ['nullable', 'string', 'max:150'],
            'management_ip' => ['required', 'ip', Rule::unique('network_bras_management_ips', 'management_ip')
                ->where('network_access_server_id', $this->route('bras')?->id)->ignore($this->route('managementIp'))],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}
