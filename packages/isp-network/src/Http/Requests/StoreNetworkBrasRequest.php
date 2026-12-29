<?php

namespace Modules\IspNetwork\Http\Requests;

use App\Support\SavedSecret;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\NetworkAccessServer;

class StoreNetworkBrasRequest extends FormRequest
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
        $bras = $this->route('bras');

        return [
            'infra_pop_id' => ['nullable', 'integer', 'exists:infra_pops,id'],
            'freeradius_server_id' => ['nullable', 'integer', 'exists:freeradius_servers,id'],
            'code' => ['nullable', 'string', 'max:255', 'alpha_dash', Rule::unique('network_access_servers', 'code')->ignore($bras)],
            'name' => ['required', 'string', 'max:255', Rule::unique('network_access_servers', 'name')->ignore($bras)],
            'vendor' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'device_type' => ['required', Rule::in(NetworkAccessServer::DEVICE_TYPES)],
            'hostname' => ['nullable', 'string', 'max:255'],
            'management_ip' => ['nullable', 'ip'],
            'api_port' => ['nullable', 'integer', 'between:1,65535'],
            'api_username' => ['nullable', 'string', 'max:255'],
            // In modifica, un campo vuoto lascia invariata la password già salvata.
            'api_password' => ['nullable', 'string', 'max:255'],
            'api_ssl' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::in(InfrastructurePop::STATUSES)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => SavedSecret::requireWhenMoved($validator, $this->route('bras'), 'api_password', ['management_ip', 'hostname', 'api_port'])];
    }
}
