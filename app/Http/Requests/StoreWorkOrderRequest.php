<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:work_orders.assign'.
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_site_id' => ['required', 'integer', 'exists:customer_sites,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'scheduled_start' => ['required', 'date'],
            'scheduled_end' => ['required', 'date', 'after:scheduled_start'],
            'status' => ['required', Rule::in(['scheduled', 'in_progress', 'completed', 'cancelled'])],
            'priority' => ['required', Rule::in(['low', 'medium', 'high', 'urgent'])],
            // technician_id: assegnazione vera a un account. technician_name
            // resta come alternativa in testo libero SOLO per chi non ha
            // ancora un account nel gestionale (es. un collaboratore esterno
            // occasionale) - se è valorizzato technician_id, ha sempre la
            // precedenza (vedi WorkOrder::technicianDisplayName()).
            'technician_id' => ['nullable', 'integer', 'exists:users,id'],
            'technician_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'customer_site_id.required' => 'Seleziona la sede dell’intervento.',
            'customer_site_id.exists' => 'La sede selezionata non è disponibile.',
            'title.required' => 'Inserisci il titolo dell’intervento.',
            'scheduled_start.required' => 'Indica l’inizio pianificato.',
            'scheduled_end.required' => 'Indica la fine pianificata.',
            'scheduled_end.after' => 'La fine deve essere successiva all’inizio.',
        ];
    }
}
