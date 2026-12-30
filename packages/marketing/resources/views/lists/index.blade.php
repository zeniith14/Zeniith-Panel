@extends('layouts.app')

@section('title', 'Marketing — Liste contatti')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Liste contatti</h1>
            <p class="text-sm text-ink-500">Organizza gli iscritti in liste tematiche o importa direttamente i clienti del gestionale.</p>
        </div>
        @can('marketing.create')
            <button type="button" @click="$dispatch('open-modal', 'new-list')" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                <x-icon name="plus" class="h-4 w-4" />
                Nuova lista
            </button>
        @endcan
    </div>

    @include('marketing::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($lists as $l)
            <a href="{{ route('marketing.lists.show', $l) }}" class="rounded-2xl border border-ink-100 bg-white p-5 transition hover:border-brand-300">
                <h2 class="text-base font-semibold text-ink-900">{{ $l->name }}</h2>
                @if ($l->description)<p class="mt-1 text-xs text-ink-500">{{ $l->description }}</p>@endif
                <div class="mt-4 flex items-center gap-4 text-xs">
                    <span class="font-semibold text-success-700">{{ $l->subscribed_count }} iscritti</span>
                    <span class="text-ink-400">{{ $l->unsubscribed_count }} disiscritti</span>
                </div>
            </a>
        @empty
            <p class="col-span-3 rounded-2xl border border-ink-100 bg-white p-8 text-center text-sm text-ink-400">Nessuna lista contatti creata.</p>
        @endforelse
    </div>

    <section class="mt-6 rounded-2xl border border-ink-100 bg-white p-5" aria-labelledby="suppressions-title">
        <h2 id="suppressions-title" class="text-sm font-semibold text-ink-900">Lista di esclusione</h2>
        <p class="mt-1 text-xs text-ink-500">A questi indirizzi non parte nessuna campagna, in qualunque lista siano.</p>
        @can('marketing.manage')
            <form method="POST" action="{{ route('marketing.suppressions.store') }}" class="mt-3 flex flex-wrap gap-2">
                @csrf
                <input type="email" name="email" required aria-label="Email da escludere" placeholder="Email da escludere" class="rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                <input type="text" name="reason" maxlength="255" aria-label="Motivo" placeholder="Motivo (facoltativo)" class="rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                <button type="submit" class="rounded-xl border border-ink-200 px-3.5 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Escludi</button>
            </form>
        @endcan
        @forelse ($suppressions as $suppression)
            <div class="mt-2 flex items-center justify-between border-t border-ink-100 pt-2 text-xs">
                <span><strong class="text-ink-800">{{ $suppression->email }}</strong> <span class="text-ink-500">{{ $suppression->reason }}</span></span>
                @can('marketing.manage')
                    <form method="POST" action="{{ route('marketing.suppressions.destroy', $suppression) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-critical-600 hover:underline">Togli</button>
                    </form>
                @endcan
            </div>
        @empty
            <p class="mt-3 text-xs text-ink-400">Nessun indirizzo escluso.</p>
        @endforelse
        <div class="mt-3">{{ $suppressions->links() }}</div>
    </section>
</div>

@can('marketing.create')
    <x-modal name="new-list" max-width="md">
        <form method="POST" action="{{ route('marketing.lists.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-4"><h3 class="text-base font-semibold text-ink-900">Nuova lista contatti</h3></div>
            <div class="space-y-3 px-6 py-5">
                <input type="text" name="name" required maxlength="150" placeholder="Nome lista (es. Clienti attivi)" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                <textarea name="description" rows="2" placeholder="Descrizione..." class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
            </div>
            <div class="flex justify-end gap-2 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-list')" class="rounded-xl px-4 py-2 text-sm text-ink-600">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Crea lista</button>
            </div>
        </form>
    </x-modal>
@endcan
@endsection
