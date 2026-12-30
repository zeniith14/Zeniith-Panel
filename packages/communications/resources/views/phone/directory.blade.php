@extends('layouts.app')

@section('title', 'Rubrica telefonica')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Rubrica telefonica</h1>
            <p class="text-sm text-ink-500">Numeri clienti con click-to-call e interni aziendali.</p>
        </div>
        <form method="GET" action="{{ route('communications.phone.directory') }}" class="flex gap-2">
            <input type="search" name="q" value="{{ $search }}" placeholder="Cerca nome, numero, interno…" class="rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-sm" />
            <button type="submit" class="rounded-xl bg-brand-600 px-3.5 py-1.5 text-sm font-semibold text-white">Cerca</button>
        </form>
    </div>

    @include('communications::partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white lg:col-span-2">
            <div class="border-b border-ink-100 px-4 py-3">
                <h2 class="text-sm font-semibold text-ink-900">Clienti ({{ $customers->count() }})</h2>
            </div>
            <div class="divide-y divide-ink-100">
                @forelse ($customers as $c)
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                        <div>
                            <a href="{{ route('clients.show', $c) }}" class="font-medium text-ink-900 hover:text-brand-700 hover:underline">{{ $c->name }}</a>
                            <span class="ml-2 font-mono text-xs text-ink-400">{{ $c->code }}</span>
                            @if ($c->email)<span class="block text-xs text-ink-500">{{ $c->email }}</span>@endif
                        </div>
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $c->phone) }}" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-50 px-3 py-1.5 font-mono text-xs font-semibold text-brand-700 hover:bg-brand-100">
                            <x-icon name="phone" class="h-3.5 w-3.5" />
                            {{ $c->phone }}
                        </a>
                    </div>
                @empty
                    <p class="px-4 py-6 text-center text-sm text-ink-400">Nessun cliente con numero telefonico.</p>
                @endforelse
            </div>
        </div>

        <div class="space-y-6">
            @if ($ucmExtensions->isNotEmpty())
                <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white">
                    <div class="border-b border-ink-100 px-4 py-3">
                        <h2 class="text-sm font-semibold text-ink-900">Interni centralino UCM</h2>
                    </div>
                    <div class="divide-y divide-ink-100 text-sm">
                        @foreach ($ucmExtensions as $ext)
                            <div class="flex items-center justify-between px-4 py-2.5">
                                <span class="text-ink-800">{{ $ext->employee_name }}</span>
                                <a href="tel:{{ $ext->extension }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">int. {{ $ext->extension }}</a>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white">
                <div class="border-b border-ink-100 px-4 py-3">
                    <h2 class="text-sm font-semibold text-ink-900">Colleghi ({{ $users->count() }})</h2>
                </div>
                <div class="divide-y divide-ink-100 text-sm">
                    @foreach ($users as $u)
                        <div class="px-4 py-2.5">
                            <p class="font-medium text-ink-800">{{ $u->name }}</p>
                            <p class="text-xs text-ink-500">{{ $u->email }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
