<?php

namespace Modules\IspNetwork\Http\Requests;

use Modules\IspNetwork\Models\InfrastructurePop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfrastructureRackRequest extends FormRequest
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
            'infra_pop_id' => ['nullable', 'integer', 'exists:infra_pops,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255'],
            'location_label' => ['nullable', 'string', 'max:255'],
            'rack_units' => ['nullable', 'integer', 'min:1', 'max:200'],
            'status' => ['required', Rule::in(InfrastructurePop::STATUSES)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
