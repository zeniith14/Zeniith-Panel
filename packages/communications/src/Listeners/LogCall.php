<?php

namespace Modules\Communications\Listeners;

use App\Events\CallRecorded;
use Modules\Communications\Support\Inbox;

class LogCall
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(CallRecorded $call): void
    {
        $kind = $call->incoming ? ($call->answered ? 'in arrivo' : 'persa') : ($call->answered ? 'in uscita' : 'senza risposta');
        $length = $call->answered ? ', durata '.gmdate('H:i:s', $call->seconds) : '';

        $this->inbox->receive([
            'provider' => 'comm-call',
            'external_id' => $call->externalId,
            'channel' => 'call_log',
            'address' => $call->phone,
            'body' => "Chiamata {$kind}{$length}".($call->extension ? " (interno {$call->extension})" : ''),
            'sent_at' => $call->startedAt,
            'direction' => $call->incoming ? 'inbound' : 'outbound',
        ]);
    }
}
