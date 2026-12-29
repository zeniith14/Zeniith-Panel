<div class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
    <ul class="divide-y divide-ink-100">
        @forelse ($conversations as $conversation)
            <li class="flex flex-wrap justify-between gap-3 py-2">
                <a href="{{ route('communications.index', ['conversation' => $conversation->id]) }}" class="font-medium text-brand-600">{{ $conversation->subject }}</a>
                <span class="text-ink-500">{{ \Modules\Communications\Models\Conversation::CHANNELS[$conversation->channel] ?? $conversation->channel }} · {{ \Modules\Communications\Models\Conversation::STATUSES[$conversation->status] }} · {{ $conversation->last_message_at?->format('d/m/Y H:i') }}</span>
            </li>
        @empty
            <li class="py-2 text-ink-400">Nessuna conversazione.</li>
        @endforelse
    </ul>
</div>
