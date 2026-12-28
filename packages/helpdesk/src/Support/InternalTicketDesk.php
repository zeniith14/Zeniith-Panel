<?php

namespace Modules\Helpdesk\Support;

use App\Contracts\TicketDesk;
use App\Models\User;
use App\Support\NewTicket;
use Modules\Helpdesk\Models\Ticket;
use Modules\Helpdesk\Models\TicketType;

/** Collega il ticketing interno alle parti del core che aprono ticket. */
class InternalTicketDesk implements TicketDesk
{
    public function __construct(private readonly TicketService $tickets) {}

    public function open(NewTicket $ticket): array
    {
        $typeId = $ticket->type === null
            ? null
            : TicketType::query()->whereRaw('lower(name) = ?', [mb_strtolower($ticket->type)])->value('id');

        $created = $this->tickets->open([
            'title' => mb_strimwidth($ticket->title, 0, 255, '…'),
            'description' => $ticket->description,
            'channel' => $ticket->channel,
            'customer_id' => $ticket->customer?->id,
            'customer_site_id' => $ticket->site?->id,
            'contact_email' => Contact::firstEmail($ticket->customer?->email),
            'contact_phone' => $ticket->customer?->phone,
            'assignee_id' => $ticket->assignee?->id,
            'type_id' => $typeId,
            'intervention_mode' => $ticket->interventionMode,
        ]);

        if ($ticket->textAttachment !== null) {
            $this->tickets->attachText($created, 'Trascrizione della chiamata', $ticket->textAttachment['name'], $ticket->textAttachment['content']);
        }

        return [
            'ticket_id' => $created->id,
            'ticket_number' => $created->number,
            'warnings' => $ticket->type !== null && $typeId === null ? ['ticket_type_not_found'] : [],
        ];
    }

    public function counts(User $user): array
    {
        return [
            'open' => Ticket::query()->active()->count(),
            'mine' => Ticket::query()->filtered('mine', $user)->count(),
            'unassigned' => Ticket::query()->filtered('unassigned', $user)->count(),
            'late' => Ticket::query()->late()->count(),
        ];
    }
}
