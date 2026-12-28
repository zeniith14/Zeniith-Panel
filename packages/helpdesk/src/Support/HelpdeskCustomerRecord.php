<?php

namespace Modules\Helpdesk\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Modules\Helpdesk\Models\Message;
use Modules\Helpdesk\Models\Ticket;

/** Ticket nella scheda cliente: contatore in alto ed eventi nella cronologia. */
class HelpdeskCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'tickets.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $late = Ticket::query()->late()->where('customer_id', $customer->id)->count();

        return [new CustomerCounter(
            label: 'Ticket aperti',
            icon: 'help-circle',
            count: Ticket::query()->active()->where('customer_id', $customer->id)->count(),
            url: route('tickets.index', ['customer_id' => $customer->id]),
            detail: $late > 0 ? "{$late} fuori SLA" : null,
            alert: $late > 0,
            order: 40,
        )];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        foreach (Ticket::query()->where('customer_id', $customer->id)->latest('id')->limit($limit)->get() as $ticket) {
            yield $this->event($ticket, "ticket-{$ticket->id}-opened", 'Ticket aperto', $ticket->created_at);
        }

        foreach (Ticket::query()->where('customer_id', $customer->id)->whereNotNull('resolved_at')->latest('resolved_at')->limit($limit)->get() as $ticket) {
            yield $this->event($ticket, "ticket-{$ticket->id}-resolved", 'Ticket risolto', $ticket->resolved_at);
        }

        $messages = Message::query()
            ->whereRelation('ticket', 'customer_id', $customer->id)
            ->whereIn('kind', ['reply', 'customer'])
            ->with(['ticket', 'user:id,name'])->latest('id')->limit($limit)->get();

        foreach ($messages as $message) {
            yield $this->event(
                $message->ticket,
                "ticket-message-{$message->id}",
                $message->kind === 'reply' ? 'Risposta al cliente' : 'Messaggio del cliente',
                $message->created_at,
                $message->user?->name,
                Str::limit($message->body, 500),
            );
        }
    }

    private function event(Ticket $ticket, string $key, string $title, CarbonInterface $at, ?string $author = null, ?string $body = null): CustomerEvent
    {
        return new CustomerEvent(
            key: $key,
            icon: 'help-circle',
            title: $title,
            at: $at,
            text: "{$ticket->number}: {$ticket->title}",
            author: $author,
            body: $body,
            url: route('tickets.show', $ticket),
        );
    }
}
