<?php

namespace Modules\Communications\Support;

use App\Actions\FindCustomerByPhone;
use App\Models\Customer;
use App\Models\ExternalIdentifier;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;

/** Il punto in cui entra tutto ciò che arriva da fuori, qualunque sia il canale. */
final class Inbox
{
    public function __construct(private readonly FindCustomerByPhone $byPhone) {}

    /**
     * Registra un messaggio in arrivo, una volta sola per identificativo.
     * Senza una conversazione indicata continua quella aperta con lo stesso
     * contatto sullo stesso canale.
     *
     * @param  array{provider: string, external_id: string, channel: string, address: string|null, body: string, name?: string|null, subject?: string|null, sent_at?: CarbonInterface|null, webhook_id?: int|null, direction?: string, references?: list<string>}  $message
     * @return ConversationMessage|null Null se era già stato ricevuto.
     */
    public function receive(array $message): ?ConversationMessage
    {
        $externalId = strlen($message['external_id']) > 191 ? 'sha256-'.hash('sha256', $message['external_id']) : $message['external_id'];

        if ($this->known($message['provider'], $externalId) !== null) {
            return null;
        }

        try {
            return DB::transaction(function () use ($message, $externalId): ConversationMessage {
                $conversation = $this->conversationFor($message);
                $direction = $message['direction'] ?? 'inbound';
                $at = $message['sent_at'] ?? now();

                $stored = $conversation->messages()->create([
                    'channel' => $message['channel'],
                    'direction' => $direction,
                    'body' => Str::limit($message['body'], 20000),
                    'delivery_status' => $direction === 'inbound' ? 'received' : 'sent',
                    'sent_at' => $at,
                ]);
                $stored->setExternalId($message['provider'], $externalId);

                $conversation->update([
                    'status' => $direction === 'inbound' ? 'open' : ($conversation->status ?? 'open'),
                    'is_unread' => $direction === 'inbound' ? true : ($conversation->is_unread ?? false),
                    'last_message_at' => now(),
                ]);

                return $stored;
            });
        } catch (UniqueConstraintViolationException) {
            // Lo stesso messaggio arrivato due volte insieme.
            return null;
        }
    }

    /** Il cliente di un indirizzo email o di un numero, solo se è uno soltanto. */
    public function customerFor(?string $address): ?Customer
    {
        if (blank($address)) {
            return null;
        }

        if (str_contains($address, '@')) {
            $email = mb_strtolower($address);
            $matches = Customer::query()->whereLike('email', '%'.addcslashes($email, '%_\\').'%')->get()
                ->filter(fn (Customer $customer): bool => in_array($email, preg_split('/[\s,;]+/', mb_strtolower((string) $customer->email)) ?: [], true));

            return $matches->count() === 1 ? $matches->first() : null;
        }

        $found = ($this->byPhone)($address);

        return $found['status'] === 'found' ? $found['customers'][0] : null;
    }

    private function known(string $provider, string $externalId): ?ConversationMessage
    {
        $identifier = ExternalIdentifier::query()->where('provider', $provider)
            ->where('entity_type', (new ConversationMessage)->getMorphClass())->where('external_code', $externalId)->first();

        return $identifier === null ? null : ConversationMessage::query()->find($identifier->entity_id);
    }

    /** @param array<string, mixed> $message */
    private function conversationFor(array $message): Conversation
    {
        $address = filled($message['address']) ? Str::limit($message['address'], 190, '') : null;

        // Risposta a una nostra email, ma solo se a scrivere è lo stesso contatto.
        foreach ($message['references'] ?? [] as $reference) {
            $conversation = $this->known($message['provider'], $reference)?->conversation;

            if ($conversation !== null && mb_strtolower((string) $conversation->contact_address) === mb_strtolower((string) $address)) {
                return $conversation;
            }
        }

        if ($message['channel'] !== 'email' && $address !== null) {
            $open = Conversation::query()->where('channel', $message['channel'])->where('contact_address', $address)
                ->where('webhook_id', $message['webhook_id'] ?? null)->where('status', '!=', 'closed')->latest('id')->lockForUpdate()->first();

            if ($open !== null) {
                return $open;
            }
        }

        $label = Conversation::CHANNELS[$message['channel']] ?? $message['channel'];

        return Conversation::query()->create([
            'channel' => $message['channel'],
            'subject' => Str::limit($message['subject'] ?? "{$label}: ".($message['name'] ?? $address ?? 'sconosciuto'), 250, ''),
            'contact_name' => Str::limit((string) ($message['name'] ?? ''), 190, '') ?: null,
            'contact_address' => $address,
            'webhook_id' => $message['webhook_id'] ?? null,
            'customer_id' => $this->customerFor($address)?->id,
        ]);
    }
}
