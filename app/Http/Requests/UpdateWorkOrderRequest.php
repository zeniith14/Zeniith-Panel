<?php

namespace App\Http\Requests;

use App\Models\WorkOrder;
use App\Support\Sequences\SequenceCode;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Modifica i dettagli di un ordine già creato (tecnico, data, sede,
 * titolo, priorità, descrizione) - funzionalità che prima non esisteva
 * affatto: solo lo stato era modificabile (drag&drop sulla board), il
 * resto era fissato per sempre alla creazione.
 */
class UpdateWorkOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:work_orders.assign'.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_site_id' => ['required', 'integer', 'exists:customer_sites,id'],
            'code' => [
                Rule::excludeIf(! app(SequenceGenerator::class)->isEditable('work_order')),
                'sometimes', 'required', ...SequenceCode::rules(WorkOrder::class, 'code', $this->route('workOrder')),
            ],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'scheduled_start' => ['required', 'date'],
            'scheduled_end' => ['required', 'date', 'after:scheduled_start'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high', 'urgent'])],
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
            ...SequenceCode::messages('code'),
            'code.required' => 'Il codice dell’ordine non può essere vuoto.',
            'customer_site_id.required' => 'Seleziona la sede dell’intervento.',
            'title.required' => 'Inserisci il titolo dell’intervento.',
            'scheduled_start.required' => 'Indica l’inizio pianificato.',
            'scheduled_end.required' => 'Indica la fine pianificata.',
            'scheduled_end.after' => 'La fine deve essere successiva all’inizio.',
        ];
    }
}
