@props(['action', 'method' => 'POST', 'cancel'])

<form method="POST" action="{{ $action }}" class="max-w-4xl space-y-5 rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
    @csrf
    @if (strtoupper($method) !== 'POST') @method($method) @endif
    <div class="grid gap-4 md:grid-cols-2">
        {{ $slot }}
    </div>
    <div class="flex items-center gap-3 border-t border-ink-100 pt-4">
        <button class="inline-flex rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white">Salva</button>
        <a href="{{ $cancel }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</a>
    </div>
</form>
