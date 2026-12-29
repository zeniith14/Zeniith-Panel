<?php

namespace Modules\Communications\Jobs;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Communications\Models\Webhook;
use Modules\Communications\Support\Inbox;

class ReceiveWebhookMessage implements ShouldQueue
{
    use Queueable;

    /** @param array{external_id: string, from: string, text: string, name?: string|null, sent_at?: string|null} $payload */
    public function __construct(public readonly int $webhookId, public readonly array $payload) {}

    public function handle(Inbox $inbox): void
    {
        $webhook = Webhook::query()->find($this->webhookId);

        if ($webhook === null) {
            return;
        }

        $inbox->receive([
            'provider' => "comm-webhook-{$webhook->id}",
            'external_id' => $this->payload['external_id'],
            'channel' => $webhook->channel,
            'address' => $this->payload['from'],
            'name' => $this->payload['name'] ?? null,
            'body' => $this->payload['text'],
            'sent_at' => isset($this->payload['sent_at']) ? CarbonImmutable::parse($this->payload['sent_at'])->utc() : null,
            'webhook_id' => $webhook->id,
        ]);
    }
}
