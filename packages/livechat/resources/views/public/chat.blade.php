@extends('layouts.public')

@section('title', 'Chat')

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    <div class="space-y-3 {{ $card }}">
        <ul id="chat-log" class="space-y-2" aria-live="polite"></ul>
        <p id="chat-closed" class="text-ink-500" hidden>La chat è chiusa. Grazie.</p>
        <form id="chat-form" class="flex gap-2"><input id="chat-body" required maxlength="2000" aria-label="Messaggio" class="{{ $input }}"><button class="rounded-xl bg-brand-600 px-4 font-semibold text-white">Invia</button></form>
    </div>
    <script>
        (() => {
            const url = @js(route('chat.messages', $chat->token)), token = @js(csrf_token());
            const log = document.getElementById('chat-log'), form = document.getElementById('chat-form'), field = document.getElementById('chat-body');
            let last = 0;
            const load = async () => {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) return;
                const data = await response.json();
                for (const message of data.messages.filter((m) => m.id > last)) {
                    const item = document.createElement('li');
                    item.textContent = message.body;
                    item.className = 'rounded-xl p-2 ' + (message.mine ? 'ml-8 bg-brand-50' : 'mr-8 bg-ink-100');
                    log.append(item);
                    last = message.id;
                }
                if (data.closed) { form.hidden = true; document.getElementById('chat-closed').hidden = false; }
            };
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const body = field.value;
                const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify({ body }) });
                if (response.ok) { field.value = ''; await load(); }
            });
            load();
            setInterval(load, 4000);
        })();
    </script>
@endsection
