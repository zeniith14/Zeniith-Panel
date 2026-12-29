<?php

namespace Modules\Communications\Support;

use App\Contracts\TicketDesk;
use App\Models\User;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;

final class ConversationPresenter
{
    /** @return array<string, mixed> */
    public function summary(Conversation $conversation): array
    {
        return [
            'id' => $conversation->id,
            'channel' => $conversation->channel,
            'subject' => $conversation->subject,
            'status' => $conversation->status,
            'contact' => $conversation->contact_name ?? $conversation->contact_address,
            'customer' => $conversation->customer?->name,
            'assignee' => $conversation->assignee?->name,
            'unread' => $conversation->is_unread,
            'at' => $conversation->last_message_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Conversation $conversation, User $viewer): array
    {
        $conversation->load(['customer', 'assignee', 'webhook', 'messages.user']);

        return [
            ...$this->summary($conversation),
            'address' => $conversation->contact_address,
            'assignee_id' => $conversation->assignee_id,
            'customer_url' => $conversation->customer !== null && $viewer->can('clients.view') ? route('clients.show', $conversation->customer) : null,
            // Si risponde per email, o a un webhook che ha un indirizzo per le risposte.
            'can_answer' => $conversation->contact_address !== null && ($conversation->channel === 'email'
                || (in_array($conversation->channel, Conversation::WEBHOOK_CHANNELS, true) && filled($conversation->webhook?->outbound_url))),
            'ticket' => $conversation->ticket_id,
            'can_open_ticket' => $conversation->ticket_id === null && app()->bound(TicketDesk::class) && $viewer->can('tickets.create'),
            'messages' => $conversation->messages->map(fn (ConversationMessage $message): array => [
                'id' => $message->id,
                'channel' => $message->channel,
                'direction' => $message->direction,
                'body' => $message->body,
                'author' => $message->user?->name,
                'delivery' => $message->delivery_status,
                'error' => $message->delivery_error,
                'at' => $message->sent_at->toIso8601String(),
            ])->all(),
        ];
    }
}
