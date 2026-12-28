<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class FindVoiceCustomerByPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Può essere vuoto o "anonymous" quando il chiamante nasconde il numero.
            'phone' => ['nullable', 'string', 'max:64'],
        ];
    }
}
