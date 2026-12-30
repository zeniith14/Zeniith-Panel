@extends('layouts.app')

@section('title', 'Live chat')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <p class="text-sm"><a class="text-brand-600" href="{{ route('chat.start') }}">Pagina della chat per i visitatori</a></p>
        <div class="grid gap-4 md:grid-cols-3" @if (! $chat) x-data x-init="setTimeout(() => location.reload(), 15000)" @endif>
            <div class="{{ $card }} text-sm"><h2 class="font-semibold">Aperte</h2>
                @forelse ($open as $row)<a class="block border-t border-ink-100 py-1 text-brand-600" href="{{ route('livechat.index', ['chat' => $row->id]) }}">{{ $row->visitor_name }} · {{ $row->updated_at->toDisplayTimezone()->format('H:i') }}</a>@empty<p class="text-ink-500">Nessuna.</p>@endforelse
                <h2 class="mt-3 font-semibold">Chiuse</h2>
                @foreach ($closed as $row)<a class="block border-t border-ink-100 py-1 text-ink-500" href="{{ route('livechat.index', ['chat' => $row->id]) }}">{{ $row->visitor_name }}</a>@endforeach
            </div>
            @if ($chat)
                <div class="{{ $card }} space-y-2 text-sm md:col-span-2">
                    <div class="flex gap-3"><p class="mr-auto font-semibold">{{ $chat->visitor_name }} {{ $chat->visitor_email }}</p><a class="text-brand-600" href="{{ route('livechat.index', ['chat' => $chat->id]) }}">Aggiorna</a></div>
                    @foreach ($chat->messages as $message)<p @class(['rounded-xl p-2', 'ml-8 bg-brand-50' => $message->user_id, 'mr-8 bg-ink-100' => ! $message->user_id])>{{ $message->body }}</p>@endforeach
                    @if (! $chat->closed_at)
                        <form method="POST" action="{{ route('livechat.reply', $chat->id) }}" class="flex gap-2">@csrf<input name="body" required maxlength="2000" autofocus aria-label="Risposta" class="{{ $input }}"><button class="{{ $primary }}">Invia</button></form>
                        <form method="POST" action="{{ route('livechat.close', $chat->id) }}">@csrf<button class="text-critical-600">Chiudi chat</button></form>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endsection
