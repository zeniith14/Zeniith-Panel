@extends('layouts.app')

@section('title', 'Inventario Apparati')

@php
    $statusMeta = [
        'in_stock' => ['label' => 'In magazzino', 'class' => 'bg-info-50 text-info-700', 'dot' => 'bg-info-500'],
        'deployed' => ['label' => 'Installato', 'class' => 'bg-success-50 text-success-700', 'dot' => 'bg-success-500'],
        'maintenance' => ['label' => 'In manutenzione', 'class' => 'bg-warning-50 text-warning-700', 'dot' => 'bg-warning-500'],
        'retired' => ['label' => 'Dismesso', 'class' => 'bg-ink-100 text-ink-500', 'dot' => 'bg-ink-400'],
    ];

    $categoryLabels = [
        'router' => 'Router',
        'ont' => 'ONT',
        'antenna' => 'Antenna',
        'switch' => 'Switch',
        'access_point' => 'Access Point',
        'modem' => 'Modem',
    ];
@endphp

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="assets-filters"]', 'title' => 'Filtrare per stato', 'text' => 'In magazzino, installato, in manutenzione o dismesso: clicca uno stato per vedere solo quegli apparati.'],
            ['selector' => '[data-tour="assets-table"]', 'title' => 'Dove si trova ogni apparato', 'text' => 'Seriale, MAC e, se installato, il cliente e la sede dove si trova ora. Clicca il cliente per aprirne la scheda.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-light text-ink-800">Inventario apparati</h2>
            <p class="mt-1 text-sm text-ink-500">{{ $assets->total() }} apparati totali · dati di sviluppo</p>
        </div>
    </div>

    {{-- Filtri per stato --}}
    <div data-tour="assets-filters" class="mb-5 flex flex-wrap gap-2">
        <a
            href="{{ route('assets.index') }}"
            class="rounded-xl border px-3 py-1.5 text-xs font-medium transition
                {{ $currentStatus === '' ? 'border-brand-500 bg-brand-50 text-brand-700' : 'border-ink-200 text-ink-500 hover:bg-ink-50' }}"
        >
            Tutti ({{ $counts->sum() }})
        </a>
        @foreach ($statusMeta as $key => $meta)
            <a
                href="{{ route('assets.index', ['status' => $key]) }}"
                class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-1.5 text-xs font-medium transition
                    {{ $currentStatus === $key ? 'border-brand-500 bg-brand-50 text-brand-700' : 'border-ink-200 text-ink-500 hover:bg-ink-50' }}"
            >
                <span class="h-1.5 w-1.5 rounded-full {{ $meta['dot'] }}"></span>
                {{ $meta['label'] }} ({{ $counts[$key] ?? 0 }})
            </a>
        @endforeach
    </div>

    <div
        data-tour="assets-table"
        x-data="{ ready: false }"
        x-init="$nextTick(() => ready = true)"
        class="overflow-hidden rounded-2xl border border-ink-200 bg-white/70 shadow-sm shadow-ink-900/5 backdrop-blur-sm"
    >
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <th class="px-4 py-3">Apparato</th>
                        <th class="px-4 py-3">Categoria</th>
                        <th class="px-4 py-3">Seriale</th>
                        <th class="px-4 py-3">MAC</th>
                        <th class="px-4 py-3">Installato presso</th>
                        <th class="px-4 py-3">Stato</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($assets as $i => $asset)
                        @php $activeAssignment = $asset->currentAssignment->first(); @endphp
                        <tr
                            x-show="ready"
                            x-transition:enter="transition ease-spring duration-300"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            style="transition-delay: {{ $i * 30 }}ms"
                            class="hover:bg-brand-50/70"
                        >
                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand-500 text-white">
                                        <x-icon name="signal" class="h-4.5 w-4.5" />
                                    </span>
                                    <span class="font-medium text-ink-900">{{ $asset->profile->label }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3.5">
                                <span class="zn-badge bg-ink-100 text-ink-600">
                                    {{ $categoryLabels[$asset->profile->category] ?? $asset->profile->category }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 font-mono text-xs text-ink-700">{{ $asset->serial_number }}</td>
                            <td class="px-4 py-3.5 font-mono text-xs text-ink-500">{{ $asset->mac_address ?? '-' }}</td>
                            <td class="px-4 py-3.5">
                                @if ($activeAssignment)
                                    <a href="{{ route('clients.show', $activeAssignment->site->customer) }}" class="text-ink-700 hover:text-brand-600 hover:underline">
                                        {{ $activeAssignment->site->customer->name }}
                                    </a>
                                    <p class="text-xs text-ink-400">{{ $activeAssignment->site->name }}</p>
                                @else
                                    <span class="text-ink-400">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5">
                                <span class="zn-badge {{ $statusMeta[$asset->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $statusMeta[$asset->status]['dot'] ?? 'bg-ink-400' }}"></span>
                                    {{ $statusMeta[$asset->status]['label'] ?? ucfirst($asset->status) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-ink-400">Nessun apparato in inventario.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($assets->hasPages())
            <div class="border-t border-ink-100 px-4 py-3">
                {{ $assets->links() }}
            </div>
        @endif
    </div>

@endsection
