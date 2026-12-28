<?php

namespace Modules\IspNetwork\Http\Requests;

use Modules\IspNetwork\Models\InfrastructureLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfrastructureLinkRequest extends FormRequest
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
            'source_port_id' => ['nullable', 'integer', 'exists:infra_node_ports,id'],
            'target_port_id' => ['nullable', 'integer', 'exists:infra_node_ports,id'],
            'source_node_id' => ['nullable', 'integer', 'exists:infra_nodes,id'],
            'target_node_id' => ['nullable', 'integer', 'exists:infra_nodes,id'],
            'link_type' => ['required', Rule::in(InfrastructureLink::LINK_TYPES)],
            'access_type' => ['nullable', Rule::in(InfrastructureLink::ACCESS_TYPES)],
            'relationship_role' => ['nullable', Rule::in(InfrastructureLink::ROLES)],
            'topology_tier' => ['nullable', Rule::in(InfrastructureLink::TIERS)],
            'propagation_domain' => ['nullable', Rule::in(InfrastructureLink::DOMAINS)],
            'is_customer_edge' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::in(InfrastructureLink::STATUSES)],
            'capacity' => ['nullable', 'string', 'max:255'],
            'medium' => ['nullable', 'string', 'max:255'],
            'vlan' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
