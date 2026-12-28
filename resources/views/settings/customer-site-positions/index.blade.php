@extends('layouts.app')

@section('title', 'Posizioni sedi')

@section('content')
    @php
        $tourSteps = [
            ['selector' => '[data-tour="positions-filters"]', 'title' => 'Trovare una sede', 'text' => 'Cerca per nome cliente, indirizzo o CAP, oppure filtra solo quelle geolocalizzate o senza posizione.'],
            ['selector' => '[data-tour="positions-table"]', 'title' => 'Correggere le coordinate', 'text' => 'Puoi geolocalizzare automaticamente dall\'indirizzo oppure inserire latitudine/longitudine a mano: le coordinate manuali hanno sempre la precedenza su quelle automatiche.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Impostazioni clienti</p>
                <h1 class="mt-1 text-xl font-light text-ink-800">Posizioni sedi</h1>
                <p class="mt-1 text-sm text-ink-500">Correggi le coordinate oppure ricavale automaticamente dall'indirizzo.</p>
            </div>
            <a href="{{ route('map') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">
                <x-icon name="map-pin" class="h-4 w-4" />
                Apri mappa clienti
            </a>
        </div>

        @if (session('success'))
            <div class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm font-medium text-success-800">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm font-medium text-critical-800">
                {{ $errors->first() }}
            </div>
        @endif

        <form data-tour="positions-filters" method="GET" action="{{ route('settings.customer-site-positions.index') }}" class="grid gap-3 rounded-2xl border border-ink-200 bg-white p-4 shadow-sm sm:grid-cols-[minmax(15rem,1fr)_12rem_auto_auto] sm:items-end">
            <label>
                <span class="mb-1.5 block text-xs font-semibold text-ink-600">Cerca cliente o sede</span>
                <span class="relative block">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" />
                    <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nome, indirizzo, città o CAP" class="w-full rounded-xl border border-ink-200 bg-white py-2.5 pl-9 pr-3 text-sm text-ink-800 outline-none transition focus:border-brand-600 focus:ring-2 focus:ring-brand-100">
                </span>
            </label>

            <label>
                <span class="mb-1.5 block text-xs font-semibold text-ink-600">Stato coordinate</span>
                <select name="status" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 outline-none transition focus:border-brand-600 focus:ring-2 focus:ring-brand-100">
                    <option value="">Tutte le sedi</option>
                    <option value="mapped" @selected($filters['status'] === 'mapped')>Geolocalizzate</option>
                    <option value="unmapped" @selected($filters['status'] === 'unmapped')>Senza posizione</option>
                </select>
            </label>

            <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700">Filtra</button>
            <a href="{{ route('settings.customer-site-positions.index') }}" class="rounded-xl border border-ink-200 bg-white px-4 py-2.5 text-center text-sm font-semibold text-ink-700 transition hover:bg-ink-50">Reset</a>
        </form>

        <div data-tour="positions-table" class="overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-3 border-b border-ink-200 px-4 py-3 sm:px-5">
                <div>
                    <p class="font-semibold text-ink-900">Sedi clienti</p>
                    <p class="mt-0.5 text-xs text-ink-500">Le coordinate manuali hanno sempre la precedenza.</p>
                </div>
                <span class="zn-badge bg-ink-100 text-ink-600">{{ $sites->total() }} sedi</span>
            </div>

            <div class="divide-y divide-ink-100 lg:hidden">
                @forelse ($sites as $site)
                    @include('settings.customer-site-positions.partials.site-card', ['site' => $site])
                @empty
                    <p class="px-5 py-10 text-center text-sm text-ink-500">Nessuna sede trovata.</p>
                @endforelse
            </div>

            <div class="hidden overflow-x-auto lg:block">
                <table class="min-w-full text-sm">
                    <thead class="bg-ink-100 text-xs uppercase tracking-wide text-ink-600">
                        <tr>
                            <th class="px-5 py-3 text-left font-semibold">Cliente e sede</th>
                            <th class="px-5 py-3 text-left font-semibold">Indirizzo</th>
                            <th class="px-5 py-3 text-left font-semibold">Posizione</th>
                            <th class="px-5 py-3 text-right font-semibold">Coordinate manuali</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($sites as $site)
                            @php
                                $hasCoordinates = $site->hasCoordinates();
                                $isAutomatic = $site->position_source === 'automatic';
                            @endphp
                            <tr class="align-top">
                                <td class="px-5 py-4">
                                    <a href="{{ route('clients.show', $site->customer) }}" class="font-semibold text-ink-900 transition hover:text-brand-700">{{ $site->customer?->name ?? 'Cliente' }}</a>
                                    <p class="mt-1 text-xs text-ink-500">{{ $site->name ?: 'Sede' }}</p>
                                </td>
                                <td class="max-w-xs px-5 py-4 text-sm leading-5 text-ink-600">{{ $site->fullAddress() ?? 'Indirizzo non disponibile' }}</td>
                                <td class="px-5 py-4">
                                    @if ($hasCoordinates)
                                        <span class="zn-badge {{ $isAutomatic ? 'bg-info-50 text-info-700' : 'bg-success-50 text-success-700' }}">
                                            {{ $isAutomatic ? 'Automatica' : 'Manuale' }}
                                        </span>
                                        <p class="mt-2 font-mono text-xs text-ink-500">{{ $site->lat }}, {{ $site->lng }}</p>
                                    @else
                                        <span class="zn-badge bg-warning-50 text-warning-700">Senza posizione</span>
                                    @endif

                                    @if (! $site->hasManualCoordinates())
                                        <form method="POST" action="{{ route('settings.customer-site-positions.geocode', $site) }}" class="mt-2">
                                            @csrf
                                            <button type="submit" class="text-xs font-semibold text-brand-700 transition hover:text-brand-600">Geolocalizza dall'indirizzo</button>
                                        </form>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    <form method="POST" action="{{ route('settings.customer-site-positions.update', $site) }}" class="flex justify-end gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <label>
                                            <span class="sr-only">Latitudine di {{ $site->name }}</span>
                                            <input type="number" step="0.0000001" name="lat" value="{{ $site->lat }}" placeholder="Latitudine" class="w-32 rounded-lg border border-ink-200 px-2.5 py-2 text-xs text-ink-800 outline-none focus:border-brand-600 focus:ring-2 focus:ring-brand-100">
                                        </label>
                                        <label>
                                            <span class="sr-only">Longitudine di {{ $site->name }}</span>
                                            <input type="number" step="0.0000001" name="lng" value="{{ $site->lng }}" placeholder="Longitudine" class="w-32 rounded-lg border border-ink-200 px-2.5 py-2 text-xs text-ink-800 outline-none focus:border-brand-600 focus:ring-2 focus:ring-brand-100">
                                        </label>
                                        <button type="submit" class="rounded-lg bg-brand-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-brand-700">Salva</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-10 text-center text-sm text-ink-500">Nessuna sede trovata.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($sites->hasPages())
                <div class="border-t border-ink-200 px-4 py-3 sm:px-5">{{ $sites->links() }}</div>
            @endif
        </div>
    </div>
@endsection
