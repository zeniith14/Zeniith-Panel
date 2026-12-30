<?php

namespace Modules\Communications\Support;

use App\Models\Customer;
use App\Models\User;
use App\Support\CustomerRecord\CustomerCounter;
use App\Support\CustomerRecord\CustomerEvent;
use App\Support\CustomerRecord\CustomerRecordSource;
use Modules\Communications\Models\CallRecord;
use Modules\Communications\Models\Conversation;

/** Conversazioni e chiamate nella scheda cliente. */
final class CommunicationCustomerRecord implements CustomerRecordSource
{
    public function permission(): ?string
    {
        return 'communications.view';
    }

    public function counters(Customer $customer, User $user): array
    {
        $openConversations = Conversation::query()
            ->where('customer_id', $customer->id)
            ->where('status', '!=', 'closed')
            ->count();

        $totalConversations = Conversation::query()->where('customer_id', $customer->id)->count();
        $missedCalls = CallRecord::query()
            ->where('customer_id', $customer->id)
            ->where('direction', 'inbound')
            ->whereIn('status', ['missed', 'voicemail'])
            ->where('follow_up_done', false)
            ->count();

        return [new CustomerCounter(
            label: 'Comunicazioni',
            icon: 'phone',
            count: $totalConversations,
            url: route('communications.index'),
            detail: match (true) {
                $missedCalls > 0 => $missedCalls === 1 ? '1 chiamata da richiamare' : "{$missedCalls} da richiamare",
                $openConversations > 0 => "{$openConversations} aperte",
                default => null,
            },
            alert: $missedCalls > 0,
            order: 60,
        )];
    }

    public function events(Customer $customer, User $user, int $limit): iterable
    {
        yield from Conversation::query()
            ->where('customer_id', $customer->id)
            ->orderByDesc('last_message_at')
            ->limit($limit)
            ->get()
            ->map(fn (Conversation $conversation): CustomerEvent => new CustomerEvent(
                key: "comm-conv-{$conversation->id}",
                icon: $conversation->channel === 'call_log' ? 'phone' : 'bell',
                title: (Conversation::CHANNELS[$conversation->channel] ?? $conversation->channel).': '.$conversation->subject,
                at: $conversation->last_message_at ?? $conversation->created_at,
                text: 'Stato: '.(Conversation::STATUSES[$conversation->status] ?? $conversation->status),
                url: route('communications.index', ['conversation' => $conversation->id]),
            ));

        yield from CallRecord::query()
            ->where('customer_id', $customer->id)
            ->with('user:id,name')
            ->orderByDesc('started_at')
            ->limit($limit)
            ->get()
            ->map(fn (CallRecord $call): CustomerEvent => new CustomerEvent(
                key: "comm-call-{$call->id}",
                icon: 'phone',
                title: 'Chiamata '.mb_strtolower(CallRecord::DIRECTIONS[$call->direction] ?? $call->direction).' ('.mb_strtolower(CallRecord::STATUSES[$call->status] ?? $call->status).')',
                at: $call->started_at,
                text: trim($call->phone.($call->duration_seconds > 0 ? ' · durata '.$call->formattedDuration() : '').($call->notes ? ' — '.$call->notes : '')),
                author: $call->user?->name,
                url: route('communications.phone.index', ['q' => $call->phone]),
            ));
    }
}
