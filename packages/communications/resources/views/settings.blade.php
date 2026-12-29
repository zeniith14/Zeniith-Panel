@extends('layouts.app')

@section('title', 'Caselle e webhook')

@section('content')
    @php $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="max-w-4xl space-y-4">
        <div>
            <a href="{{ route('communications.index') }}" class="text-sm font-medium text-brand-600">Comunicazioni</a>
            <h1 class="text-xl font-light text-ink-800">Caselle e webhook</h1>
        </div>
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif
        @if (session('secret'))
            <div role="status" class="rounded-xl border border-ink-200 bg-warning-50 p-3 text-sm text-warning-700">
                Copia il segreto adesso: non sarà più mostrato.
                <code class="mt-1 block select-all break-all rounded-lg bg-white px-3 py-2 text-xs text-ink-800">{{ session('secret') }}</code>
            </div>
        @endif

        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <h2 class="font-semibold text-ink-900">Caselle email</h2>
            <p class="text-xs text-ink-500">Si leggono senza modificarle. Le risposte partono dalla posta configurata nel pannello: usa lo stesso indirizzo come mittente, così le repliche tornano qui.</p>
            <ul class="mt-2 divide-y divide-ink-100">
                @foreach ($mailboxes as $mailbox)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span>{{ $mailbox->address }} @if ($mailbox->last_error)<span class="block text-xs text-danger-600">{{ $mailbox->last_error }}</span>@endif</span>
                        <form method="POST" action="{{ route('communications.mailboxes.destroy', $mailbox) }}">@csrf @method('DELETE')<button class="text-xs text-danger-600">Togli</button></form>
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('communications.mailboxes.store') }}" class="mt-3 flex flex-wrap gap-2">
                @csrf
                <input type="email" name="address" required placeholder="Indirizzo" aria-label="Indirizzo" value="{{ old('address') }}" class="{{ $input }}">
                <input name="host" required placeholder="Server IMAP" aria-label="Server IMAP" value="{{ old('host') }}" class="{{ $input }}">
                <input type="number" name="port" required value="{{ old('port', 993) }}" aria-label="Porta" class="{{ $input }} w-24">
                <select name="encryption" aria-label="Cifratura" class="{{ $input }}"><option value="ssl">SSL/TLS</option><option value="starttls">STARTTLS</option><option value="none">Nessuna</option></select>
                <input name="username" required placeholder="Utente" aria-label="Utente" autocomplete="off" value="{{ old('username') }}" class="{{ $input }}">
                <input type="password" name="password" required placeholder="Password" aria-label="Password" autocomplete="new-password" class="{{ $input }}">
                <button class="rounded-xl bg-brand-600 px-4 py-2 font-semibold text-white">Aggiungi</button>
            </form>
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <h2 class="font-semibold text-ink-900">Webhook</h2>
            <ul class="mt-2 divide-y divide-ink-100">
                @foreach ($webhooks as $webhook)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span>{{ $webhook->name }} · {{ \Modules\Communications\Models\Conversation::CHANNELS[$webhook->channel] }}
                            <code class="block select-all break-all text-xs text-ink-500">{{ route('communications.webhook', $webhook->slug) }}</code></span>
                        <form method="POST" action="{{ route('communications.webhooks.destroy', $webhook) }}">@csrf @method('DELETE')<button class="text-xs text-danger-600">Togli</button></form>
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('communications.webhooks.store') }}" class="mt-3 flex flex-wrap gap-2">
                @csrf
                <input name="name" required maxlength="100" placeholder="Nome" aria-label="Nome" class="{{ $input }}">
                <select name="channel" aria-label="Canale" class="{{ $input }}">
                    @foreach (\Modules\Communications\Models\Conversation::WEBHOOK_CHANNELS as $channel)<option value="{{ $channel }}">{{ \Modules\Communications\Models\Conversation::CHANNELS[$channel] }}</option>@endforeach
                </select>
                <input name="outbound_url" type="url" maxlength="500" placeholder="Indirizzo per le risposte (facoltativo)" aria-label="Indirizzo per le risposte" class="{{ $input }} min-w-64 flex-1">
                <button class="rounded-xl bg-brand-600 px-4 py-2 font-semibold text-white">Crea</button>
            </form>
            <div class="mt-4 space-y-2 border-t border-ink-100 pt-3 text-xs text-ink-600">
                <p class="font-semibold">Come si chiama</p>
                <p>POST in JSON con <code>external_id</code>, <code>from</code>, <code>text</code> e, se si vuole, <code>name</code> e <code>sent_at</code>. Intestazioni: <code>X-Timestamp</code> (secondi Unix, al massimo 5 minuti di scarto) e <code>X-Signature</code>, cioè HMAC-SHA256 in esadecimale di <code>timestamp.corpo</code> con il segreto. Risposta 202.</p>
                <p>Le risposte arrivano al tuo indirizzo con <code>id</code>, <code>to</code> e <code>text</code>, firmate nello stesso modo.</p>
            </div>
        </section>
    </div>
@endsection
