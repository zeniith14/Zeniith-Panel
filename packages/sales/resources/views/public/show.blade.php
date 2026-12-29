<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $document->type === 'contract' ? 'Contratto' : 'Preventivo' }} {{ $document->number }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-ink-50 text-ink-800">
    <main class="mx-auto max-w-xl space-y-4 px-4 py-8">
        <h1 class="text-xl font-semibold">{{ $document->type === 'contract' ? 'Contratto' : 'Preventivo' }} {{ $document->number }}</h1>
        <p class="text-sm text-ink-600">{{ $document->title }}</p>
        <a href="{{ route('sales.acceptance.pdf', $token) }}" target="_blank" rel="noopener" class="inline-block rounded-xl border border-ink-200 bg-white px-4 py-2.5 text-sm font-semibold text-brand-600">Apri il documento (PDF)</a>

        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        @if ($link->decided_at)
            <p role="status" class="rounded-2xl border border-ink-200 bg-white p-5 text-sm font-medium">{{ $link->stateLabel() }}</p>
        @else
            <form method="POST" action="{{ route('sales.acceptance.decide', $token) }}" class="space-y-3 rounded-2xl border border-ink-200 bg-white p-5">
                @csrf
                <label class="block text-sm font-medium">Nome e cognome<input name="name" required maxlength="255" autocomplete="name" value="{{ old('name') }}" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2.5"></label>
                <label class="block text-sm font-medium">Email<input type="email" name="email" required maxlength="255" autocomplete="email" value="{{ old('email') }}" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2.5"></label>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required class="mt-1"> Ho letto il documento e rispondo a nome di chi lo riceve.</label>
                <p class="text-xs text-ink-500">Con la risposta vengono registrati nome, email, indirizzo IP e data.</p>
                <div class="flex flex-wrap gap-2">
                    <button name="decision" value="accepted" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Accetto</button>
                    <button name="decision" value="rejected" class="rounded-xl border border-ink-200 px-4 py-2.5 text-sm font-semibold text-ink-700">Rifiuto</button>
                </div>
            </form>
        @endif
    </main>
</body>
</html>
