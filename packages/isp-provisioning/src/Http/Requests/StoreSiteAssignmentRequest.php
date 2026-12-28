<?php

namespace Modules\IspProvisioning\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSiteAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'service_plan_id' => ['required', 'integer', 'exists:service_plans,id'],
            'label' => ['nullable', 'string', 'max:255'],
            'vlan_id' => ['nullable', 'integer', 'between:1,4094'],
            'connection_type' => ['required', Rule::in(['pppoe', 'static_ip', 'dhcp'])],
            'ip_address_id' => ['nullable', 'integer', 'exists:ip_addresses,id'],
            'ip_subnet_id' => ['nullable', 'integer', Rule::exists('ip_subnets', 'id')->where('subnet_kind', 'operational')],
            'ip' => ['nullable', 'ipv4'],
            'asset_assignment_id' => ['nullable', 'integer', 'exists:asset_assignments,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
