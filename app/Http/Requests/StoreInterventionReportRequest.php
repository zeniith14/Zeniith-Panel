<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreInterventionReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:intervention_reports.create'.
        return true;
    }

    public function rules(): array
    {
        return [
            'summary' => ['required', 'string', 'max:5000'],
            // Serializzato come JSON da un array di campi dinamici lato Alpine.js.
            'details_json' => ['nullable', 'string'],
            'technician_signature' => ['required', 'string', 'max:255'],
            'customer_signature' => ['nullable', 'string', 'max:255'],
            // La firma tracciata a schermo, come immagine PNG incorporata.
            'customer_signature_image' => ['nullable', 'string', 'max:300000', 'regex:#^data:image/png;base64,[A-Za-z0-9+/]+={0,2}$#'],
            'include_notes' => ['sometimes', 'boolean'],
        ];
    }
}
