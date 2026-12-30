<?php

namespace Modules\Communications\Listeners;

use App\Events\CallRecorded;
use Modules\Communications\Models\CallRecord;
use Modules\Communications\Support\Inbox;

class LogCall
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(CallRecorded $call): void
    {
        $kind = $call->incoming ? ($call->answered ? 'in arrivo' : 'persa') : ($call->answered ? 'in uscita' : 'senza risposta');
        $length = $call->answered ? ', durata '.gmdate('H:i:s', $call->seconds) : '';

        $stored = $this->inbox->receive([
            'provider' => 'comm-call',
            'external_id' => $call->externalId,
            'channel' => 'call_log',
            'address' => $call->phone,
            'body' => "Chiamata {$kind}{$length}".($call->extension ? " (interno {$call->extension})" : ''),
            'sent_at' => $call->startedAt,
            'direction' => $call->incoming ? 'inbound' : 'outbound',
        ]);

        if ($stored === null) {
            return;
        }

        $conversation = $stored->conversation;

        CallRecord::query()->firstOrCreate(
            ['external_id' => $call->externalId],
            [
                'conversation_id' => $conversation->id,
                'customer_id' => $conversation->customer_id,
                'direction' => $call->incoming ? 'inbound' : 'outbound',
                'status' => $call->answered ? 'answered' : 'missed',
                'phone' => $call->phone,
                'contact_name' => $conversation->contact_name,
                'extension' => $call->extension,
                'duration_seconds' => max(0, $call->seconds),
                'started_at' => $call->startedAt,
                'follow_up_done' => $call->answered || ! $call->incoming,
            ],
        );
    }
}
