@extends('layouts.app')

@section('title', 'Marketing — Campagne')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Marketing — Campagne email</h1>
            <p class="text-sm text-ink-500">Crea campagne mirate, invia email di prova e monitora aperture, click e disiscrizioni.</p>
        </div>
        @can('marketing.create')
            <div class="flex gap-2">
                <button type="button" @click="$dispatch('open-modal', 'new-template')" class="rounded-xl border border-ink-200 bg-white px-3.5 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Nuovo modello</button>
                <button type="button" @click="$dispatch('open-modal', 'new-campaign')" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                    <x-icon name="plus" class="h-4 w-4" />
                    Nuova campagna
                </button>
            </div>
        @endcan
    </div>

    @include('marketing::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['' => 'Tutte', ...$statuses] as $k => $label)
            <a href="{{ route('marketing.campaigns.index', array_filter(['status' => $k])) }}" class="rounded-full px-3 py-1.5 text-xs font-medium {{ $currentStatus === $k ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="mb-6 overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Codice</th>
                    <th class="px-4 py-2.5">Campagna / Oggetto</th>
                    <th class="px-4 py-2.5">Lista</th>
                    <th class="px-4 py-2.5 text-right">Inviate</th>
                    <th class="px-4 py-2.5 text-right">Aperture / Click</th>
                    <th class="px-4 py-2.5">Stato</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($campaigns as $c)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-brand-700">
                            <a href="{{ route('marketing.campaigns.show', $c) }}" class="hover:underline">{{ $c->code }}</a>
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('marketing.campaigns.show', $c) }}" class="font-medium text-ink-900 hover:underline">{{ $c->name }}</a>
                            <span class="block text-xs text-ink-500">{{ $c->subject }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-ink-600">{{ $c->list->name }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-ink-800">{{ $c->sent_count }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right text-xs tabular-nums text-ink-600">
                            {{ $c->opened_count }} ap. · {{ $c->clicked_count }} click
                        </td>
                        <td class="px-4 py-3">
                            <span class="zn-badge {{ $c->status === 'sent' ? 'bg-success-50 text-success-700' : 'bg-ink-100 text-ink-700' }}">{{ $statuses[$c->status] ?? $c->status }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <a href="{{ route('marketing.campaigns.show', $c) }}" class="text-xs font-medium text-brand-600 hover:underline">Apri</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna campagna creata.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mb-8">{{ $campaigns->links() }}</div>

    <section class="rounded-2xl border border-ink-100 bg-white p-5">
        <h2 class="mb-3 text-sm font-semibold text-ink-900">Modelli email salvati</h2>
        <div class="divide-y divide-ink-100 text-sm">
            @forelse ($templates as $tpl)
                <div class="flex items-center justify-between py-2.5">
                    <div>
                        <p class="font-medium text-ink-900">{{ $tpl->name }}</p>
                        <p class="text-xs text-ink-500">Oggetto: {{ $tpl->subject }}</p>
                    </div>
                    @can('marketing.manage')
                        <form method="POST" action="{{ route('marketing.templates.destroy', $tpl) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs text-critical-600 hover:underline">Elimina</button>
                        </form>
                    @endcan
                </div>
            @empty
                <p class="text-xs text-ink-400">Nessun modello salvato.</p>
            @endforelse
        </div>
    </section>
</div>

@can('marketing.create')
    <x-modal name="new-template" max-width="lg">
        <form method="POST" action="{{ route('marketing.templates.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-4"><h3 class="text-base font-semibold text-ink-900">Nuovo modello email</h3></div>
            <div class="space-y-3 px-6 py-5">
                <input type="text" name="name" required maxlength="150" placeholder="Nome modello *" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                <input type="text" name="subject" required maxlength="200" placeholder="Oggetto email *" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                <textarea name="body" required rows="6" placeholder="Ciao {nome}, ti scriviamo per..." class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="flex justify-end gap-2 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-template')" class="rounded-xl px-4 py-2 text-sm text-ink-600">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva modello</button>
            </div>
        </form>
    </x-modal>

    <x-modal name="new-campaign" max-width="2xl">
        <form method="POST" action="{{ route('marketing.campaigns.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-4"><h3 class="text-base font-semibold text-ink-900">Nuova campagna email</h3></div>
            <div class="space-y-3 px-6 py-5">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-ink-700">Nome campagna *</label>
                        <input type="text" name="name" required maxlength="180" placeholder="es. Newsletter Estate 2026" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-ink-700">Lista destinatari *</label>
                        <select name="list_id" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                            <option value="">Seleziona lista...</option>
                            @foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Oggetto email *</label>
                    <input type="text" name="subject" required maxlength="200" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Contenuto (Markdown, segnaposto: {nome}, {azienda}, {email}) *</label>
                    <textarea name="body" required rows="7" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <input type="text" name="cta_label" maxlength="120" placeholder="Testo pulsante CTA (facoltativo)" class="rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                    <input type="url" name="cta_url" maxlength="500" placeholder="https://... (URL pulsante tracciato)" class="rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                @can('marketing.send')
                    <label class="block text-xs font-medium text-ink-700">Programma l'invio (facoltativo)
                        <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                    </label>
                @endcan
                <div class="grid grid-cols-3 gap-2">
                    <input type="text" name="utm_source" placeholder="utm_source (es. newsletter)" class="rounded-xl border border-ink-200 px-2.5 py-1.5 text-xs" />
                    <input type="text" name="utm_medium" placeholder="utm_medium (es. email)" class="rounded-xl border border-ink-200 px-2.5 py-1.5 text-xs" />
                    <input type="text" name="utm_campaign" placeholder="utm_campaign" class="rounded-xl border border-ink-200 px-2.5 py-1.5 text-xs" />
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-campaign')" class="rounded-xl px-4 py-2 text-sm text-ink-600">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Crea campagna</button>
            </div>
        </form>
    </x-modal>
@endcan
@endsection
