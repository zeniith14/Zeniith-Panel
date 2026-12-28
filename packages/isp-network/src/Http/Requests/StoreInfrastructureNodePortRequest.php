<?php

namespace Modules\IspNetwork\Http\Requests;

use Modules\IspNetwork\Models\InfrastructureNodePort;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfrastructureNodePortRequest extends FormRequest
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
        $node = $this->route('node');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('infra_node_ports', 'name')->where('infra_node_id', $node?->id)->ignore($this->route('port'))],
            'label' => ['nullable', 'string', 'max:255'],
            'port_type' => ['required', Rule::in(InfrastructureNodePort::TYPES)],
            'status' => ['required', Rule::in(InfrastructureNodePort::STATUSES)],
            'speed' => ['nullable', 'string', 'max:255'],
            'vlan' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
