<?php

namespace Modules\IspNetwork\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Assegnazione manuale dalla pagina IP pubblici: un singolo IP oppure una subnet intera.
 */
class AssignIpRequest extends FormRequest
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
            'site_assignment_id' => ['required', 'integer', 'exists:site_assignments,id'],
            'ip_subnet_id' => ['required', 'integer', Rule::exists('ip_subnets', 'id')->where('subnet_kind', 'operational')],
            'kind' => ['required', Rule::in(['ip', 'subnet'])],
            'ip' => ['nullable', 'ipv4'],
            'connection_type' => ['nullable', Rule::in(['static_ip', 'dhcp', 'pppoe'])],
            'prefix' => ['required_if:kind,subnet', 'nullable', 'integer', 'between:1,30'],
            'network' => ['nullable', 'ipv4'],
        ];
    }
}
