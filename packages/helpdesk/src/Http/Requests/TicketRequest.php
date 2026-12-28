<?php

namespace Modules\Helpdesk\Http\Requests;

use App\Support\Sequences\SequenceCode;
use App\Support\Sequences\SequenceGenerator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Helpdesk\Models\Ticket;

/**
 * Apertura e modifica. In modifica arriva solo ciò che cambia, quindi sede e
 * servizio si controllano rispetto al cliente che il ticket avrà alla fine.
 */
class TicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Cambiando cliente o sede, i collegamenti che ne dipendono non valgono più. */
    protected function prepareForValidation(): void
    {
        $ticket = $this->ticket();
        if ($ticket === null) {
            return;
        }
        if ($this->has('customer_id') && $this->integer('customer_id') !== (int) $ticket->customer_id) {
            $this->mergeIfMissing(['customer_site_id' => null]);
        }
        if ($this->has('customer_site_id') && $this->integer('customer_site_id') !== (int) $ticket->customer_site_id) {
            $this->mergeIfMissing(['site_assignment_id' => null]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $ticket = $this->ticket();
        $presence = $ticket === null ? 'required' : 'sometimes';

        return [
            'number' => $ticket === null ? ['prohibited'] : [Rule::excludeIf(! app(SequenceGenerator::class)->isEditable('ticket')), 'sometimes', 'required', ...SequenceCode::rules(Ticket::class, 'number', $ticket)],
            'title' => [$presence, 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'customer_id' => ['sometimes', 'nullable', 'integer', 'exists:customers,id'],
            'customer_site_id' => ['sometimes', 'nullable', 'integer', Rule::exists('customer_sites', 'id')->where('customer_id', $this->input('customer_id', $ticket?->customer_id))],
            'site_assignment_id' => ['sometimes', 'nullable', 'integer', Rule::exists('site_assignments', 'id')->where('customer_site_id', $this->input('customer_site_id', $ticket?->customer_site_id))],
            'contact_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:60'],
            'team_id' => ['sometimes', 'nullable', 'integer', 'exists:helpdesk_teams,id'],
            'type_id' => ['sometimes', 'nullable', 'integer', 'exists:helpdesk_ticket_types,id'],
            'assignee_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'priority' => ['sometimes', Rule::in(array_keys(Ticket::PRIORITIES))],
            'intervention_mode' => ['sometimes', 'nullable', Rule::in(array_keys(Ticket::INTERVENTION_MODES))],
            'channel' => $ticket === null ? ['sometimes', Rule::in(['panel', 'phone', 'email'])] : ['prohibited'],
            'stage_id' => $ticket === null ? ['prohibited'] : ['sometimes', 'integer', 'exists:helpdesk_stages,id'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...SequenceCode::messages('number'),
            'number.required' => 'Il numero del ticket non può essere vuoto.',
            'title.required' => 'Scrivi un titolo per il ticket.',
            'title.max' => 'Il titolo può avere al massimo 255 caratteri.',
            'contact_email.email' => 'L’indirizzo email non è valido.',
            'customer_site_id.exists' => 'La sede non appartiene al cliente scelto.',
            'site_assignment_id.exists' => 'Il servizio non appartiene alla sede scelta.',
        ];
    }

    private function ticket(): ?Ticket
    {
        return $this->route('ticket');
    }
}
