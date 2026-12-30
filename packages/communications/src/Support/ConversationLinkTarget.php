<?php

namespace Modules\Communications\Support;

use App\Contracts\DocumentLinkTarget;
use Modules\Communications\Models\Conversation;

/** Consente di collegare documenti del core a una conversazione (es. CONV-12). */
final class ConversationLinkTarget implements DocumentLinkTarget
{
    public function key(): string
    {
        return 'conversation';
    }

    public function label(): string
    {
        return 'Conversazione';
    }

    public function find(string $code): ?int
    {
        $normalized = strtoupper(trim($code));
        if (str_starts_with($normalized, 'CONV-')) {
            $normalized = substr($normalized, 5);
        }

        if (! ctype_digit($normalized)) {
            return null;
        }

        return Conversation::query()->whereKey((int) $normalized)->value('id');
    }

    public function describe(int $id): ?array
    {
        $conversation = Conversation::query()->find($id);

        if ($conversation === null) {
            return null;
        }

        return [
            'title' => "CONV-{$conversation->id} — {$conversation->subject}",
            'url' => route('communications.index', ['conversation' => $conversation->id]),
            'customer_id' => $conversation->customer_id,
        ];
    }
}
