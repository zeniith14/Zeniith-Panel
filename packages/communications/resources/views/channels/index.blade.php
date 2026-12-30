@extends('layouts.app')

@section('title', 'Canali di team')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Canali di team</h1>
            <p class="text-sm text-ink-500">Stanze interne per coordinare vendite, tecnici e amministrazione.</p>
        </div>
        @can('communications.reply')
            <button type="button" @click="$dispatch('open-modal', 'new-channel')" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                <x-icon name="plus" class="h-4 w-4" />
                Nuovo canale
            </button>
        @endcan
    </div>

    @include('communications::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-4">
        <aside class="rounded-2xl border border-ink-200 bg-white p-3">
            <h2 class="mb-2 px-2 text-xs font-semibold uppercase tracking-wide text-ink-400">Canali</h2>
            <ul class="space-y-1">
                @forelse ($channels as $ch)
                    <li>
                        <a
                            href="{{ route('communications.channels.index', ['channel' => $ch->id]) }}"
                            class="flex items-center justify-between rounded-xl px-3 py-2 text-sm transition {{ $activeChannel?->id === $ch->id ? 'bg-brand-50 font-semibold text-brand-700' : 'text-ink-700 hover:bg-ink-50' }}"
                        >
                            <span class="truncate">{{ $ch->is_private ? '🔒' : '#' }} {{ $ch->name }}</span>
                            <span class="text-xs text-ink-400">{{ $ch->messages_count }}</span>
                        </a>
                    </li>
                @empty
                    <li class="px-2 py-4 text-xs text-ink-400">Nessun canale creato.</li>
                @endforelse
            </ul>
        </aside>

        <section class="flex flex-col rounded-2xl border border-ink-200 bg-white p-4 lg:col-span-3">
            @if ($activeChannel)
                <div class="mb-3 flex items-start justify-between border-b border-ink-100 pb-3">
                    <div>
                        <h2 class="text-base font-semibold text-ink-900">{{ $activeChannel->is_private ? '🔒' : '#' }} {{ $activeChannel->name }}</h2>
                        @if ($activeChannel->description)<p class="text-xs text-ink-500">{{ $activeChannel->description }}</p>@endif
                    </div>
                    @if (auth()->user()->isRoot() || auth()->user()->can('communications.configure') || $activeChannel->created_by === auth()->id())
                        <form method="POST" action="{{ route('communications.channels.destroy', $activeChannel) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs font-medium text-critical-600 hover:underline">Elimina canale</button>
                        </form>
                    @endif
                </div>

                <div class="mb-4 max-h-[50vh] flex-1 space-y-2.5 overflow-y-auto pr-1">
                    @forelse ($activeChannel->messages as $msg)
                        <div class="rounded-xl bg-ink-50 px-3.5 py-2.5 text-sm">
                            <div class="flex items-center justify-between text-xs text-ink-500">
                                <strong class="text-ink-800">{{ $msg->user?->name ?? 'Sistema' }}</strong>
                                <span>{{ $msg->created_at->toDisplayTimezone()->format('d/m/Y H:i') }}</span>
                            </div>
                            <p class="mt-1 whitespace-pre-wrap text-ink-800">{{ $msg->body }}</p>
                        </div>
                    @empty
                        <p class="py-8 text-center text-sm text-ink-400">Ancora nessun messaggio in questo canale.</p>
                    @endforelse
                </div>

                @can('communications.reply')
                    <form method="POST" action="{{ route('communications.channels.messages.store', $activeChannel) }}" class="flex gap-2 border-t border-ink-100 pt-3">
                        @csrf
                        <input type="text" name="body" required maxlength="10000" placeholder="Scrivi un messaggio nel canale…" class="min-w-0 flex-1 rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Invia</button>
                    </form>
                @endcan
            @else
                <p class="py-12 text-center text-sm text-ink-400">Crea il primo canale interno per iniziare a collaborare con il team.</p>
            @endif
        </section>
    </div>
</div>

@can('communications.reply')
    <x-modal name="new-channel" max-width="md">
        <form method="POST" action="{{ route('communications.channels.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-5">
                <h3 class="text-base font-semibold text-ink-900">Nuovo canale di team</h3>
            </div>
            <div class="space-y-4 px-6 py-5">
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">Nome canale *</label>
                    <input type="text" name="name" required maxlength="80" placeholder="es. generale, tecnici, commerciale" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">Descrizione</label>
                    <input type="text" name="description" maxlength="255" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <label class="flex items-center gap-2 text-sm text-ink-700">
                    <input type="checkbox" name="is_private" value="1" class="rounded border-ink-300 text-brand-600" />
                    Canale privato (visibile solo ai membri selezionati)
                </label>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">Membri (per canali privati)</label>
                    <select name="member_ids[]" multiple class="h-28 w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-3 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-channel')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Crea canale</button>
            </div>
        </form>
    </x-modal>
@endcan
@endsection
