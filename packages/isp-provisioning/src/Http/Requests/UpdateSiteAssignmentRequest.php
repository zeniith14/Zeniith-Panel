<?php

namespace Modules\IspProvisioning\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSiteAssignmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'service_plan_id' => ['required', 'integer', 'exists:service_plans,id'],
            'label' => ['nullable', 'string', 'max:255'],
            'vlan_id' => ['nullable', 'integer', 'between:1,4094'],
            'asset_assignment_id' => ['nullable', 'integer', 'exists:asset_assignments,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
