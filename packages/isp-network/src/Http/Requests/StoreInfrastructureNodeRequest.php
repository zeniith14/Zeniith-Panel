<?php

namespace Modules\IspNetwork\Http\Requests;

use Modules\IspNetwork\Models\InfrastructureNode;
use Modules\IspNetwork\Models\InfrastructurePop;
use Modules\IspNetwork\Models\InfrastructureRack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInfrastructureNodeRequest extends FormRequest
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
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', Rule::unique('infra_nodes', 'slug')->ignore($this->route('node'))],
            'node_type' => ['required', Rule::in(InfrastructureNode::TYPES)],
            'infra_pop_id' => ['nullable', 'integer', 'exists:infra_pops,id'],
            'infra_rack_id' => ['nullable', 'integer', 'exists:infra_racks,id'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'management_ip' => ['nullable', 'ip'],
            'loopback_ip' => ['nullable', 'ip'],
            'location' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(InfrastructurePop::STATUSES)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $rackId = $this->integer('infra_rack_id');
            if ($rackId === 0 || $validator->errors()->isNotEmpty()) {
                return;
            }

            $rackPop = InfrastructureRack::query()->whereKey($rackId)->value('infra_pop_id');
            $popId = $this->integer('infra_pop_id');
            if ($popId !== 0 && $rackPop !== null && (int) $rackPop !== $popId) {
                $validator->errors()->add('infra_rack_id', 'Il rack selezionato appartiene a un altro POP.');
            }
        }];
    }
}
