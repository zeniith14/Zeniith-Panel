<?php

namespace Modules\IspNetwork\Http\Requests;

use Modules\IspNetwork\Models\InfrastructurePop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfrastructureUplinkRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'source_node_id' => ['nullable', 'integer', 'exists:infra_nodes,id', 'different:target_node_id'],
            'target_node_id' => ['nullable', 'integer', 'exists:infra_nodes,id'],
            'source_pop_id' => ['nullable', 'integer', 'exists:infra_pops,id', 'different:target_pop_id'],
            'target_pop_id' => ['nullable', 'integer', 'exists:infra_pops,id'],
            'medium' => ['nullable', 'string', 'max:255'],
            'capacity_mbps' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'provider' => ['nullable', 'string', 'max:255'],
            'circuit_code' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(InfrastructurePop::STATUSES)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
