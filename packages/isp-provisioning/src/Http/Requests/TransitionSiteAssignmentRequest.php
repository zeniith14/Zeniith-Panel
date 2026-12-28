<?php

namespace Modules\IspProvisioning\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionSiteAssignmentRequest extends FormRequest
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
            'status' => ['required', Rule::in(['pending', 'validating', 'provisioning', 'active', 'suspended', 'released', 'error'])],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
