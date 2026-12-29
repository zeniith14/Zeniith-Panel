<?php

namespace Modules\Communications\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Communications\Mail\ReplyMail;
use Modules\Communications\Models\ConversationMessage;
use RuntimeException;
use Throwable;

/** Spedisce una risposta sul canale della conversazione. */
class DeliverMessage implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $messageId) {}

    public function handle(): void
    {
        $message = ConversationMessage::query()->with('conversation.webhook')->find($this->messageId);

        // Se è già partito non si rispedisce.
        if ($message === null || $message->delivery_status !== 'queued') {
            return;
        }

        $conversation = $message->conversation;

        try {
            if ($conversation->channel === 'email') {
                Mail::to($conversation->contact_address)->send(new ReplyMail($message));
            } else {
                $webhook = $conversation->webhook;

                if ($webhook === null || ! $webhook->is_active || blank($webhook->outbound_url)) {
                    throw new RuntimeException('Questo webhook non ha un indirizzo per le risposte.');
                }

                $body = json_encode([
                    'id' => $message->id,
                    'to' => $conversation->contact_address,
                    'text' => $message->body,
                ], JSON_THROW_ON_ERROR);
                $timestamp = (string) now()->timestamp;

                Http::timeout(15)->withoutRedirecting()
                    ->withHeaders(['X-Timestamp' => $timestamp, 'X-Signature' => $webhook->sign($timestamp, $body)])
                    ->withBody($body, 'application/json')
                    ->post($webhook->outbound_url)->throw();
            }

            $message->update(['delivery_status' => 'sent', 'delivery_error' => null]);
        } catch (Throwable $exception) {
            report($exception);
            $message->update(['delivery_status' => 'failed', 'delivery_error' => Str::limit($exception->getMessage(), 450)]);
        }
    }
}
