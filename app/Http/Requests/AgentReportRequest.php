<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AgentReportRequest extends FormRequest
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
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'report_type' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'summary' => ['nullable', 'array'],
            'payload' => ['required', 'array'],
            'severity' => ['nullable', 'string', 'max:50'],
            'generated_at' => ['nullable', 'date'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'platform' => ['nullable', 'in:windows,linux'],
            'os' => ['nullable', 'string', 'max:255'],
            'agent_version' => ['nullable', 'string', 'max:50'],
        ];
    }
}
