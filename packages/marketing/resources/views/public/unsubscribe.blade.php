<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestione iscrizione</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-ink-50 p-4 text-ink-800">
<div class="w-full max-w-md rounded-2xl border border-ink-200 bg-white p-6 text-center shadow-sm">
    <h1 class="text-lg font-semibold text-ink-900">Disiscrizione dalla newsletter</h1>
    <p class="mt-2 text-sm text-ink-600">Indirizzo: <strong>{{ $subscriber->email }}</strong><br>Lista: {{ $subscriber->list->name }}</p>

    @if (session('status'))
        <div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-700">{{ session('status') }}</div>
    @elseif ($subscriber->status === 'unsubscribed')
        <p class="mt-4 text-sm text-ink-500">Risulti già disiscritto da questa lista.</p>
    @else
        <form method="POST" action="{{ route('marketing.public.unsubscribe.confirm', $subscriber->unsubscribe_token) }}" class="mt-5">
            @csrf
            @if ($deliveryToken)<input type="hidden" name="d" value="{{ $deliveryToken }}" />@endif
            <label class="mb-3 flex items-start gap-2 text-left text-sm text-ink-700">
                <input type="checkbox" name="everything" value="1" class="mt-0.5 rounded border-ink-300" />
                <span>Non voglio più ricevere nessuna comunicazione promozionale.</span>
            </label>
            <button type="submit" class="w-full rounded-xl bg-critical-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-critical-700">
                Conferma disiscrizione
            </button>
        </form>
    @endif
</div>
</body>
</html>
