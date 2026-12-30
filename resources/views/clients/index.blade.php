@extends('layouts.app')

@section('title', 'Clienti')

@section('content')

    @php
        $hasTechnicalCheck = \Illuminate\Support\Facades\Route::has('clients.control.services');
        // La colonna "Servizio / IP" ha senso solo con un modulo ISP acceso.
        $hasConnectivity = \Illuminate\Support\Facades\Route::has('network-status.index') || \Illuminate\Support\Facades\Route::has('customer-services.index');
        $columnCount = ($hasConnectivity ? 6 : 5) + $extraColumns->count();
        $tourSteps = [
            ['selector' => '[data-tour="clients-table"]', 'title' => 'Anagrafica clienti', 'text' => 'L\'elenco di tutti i clienti, con il numero di sedi collegate. Clicca su una riga per aprire la scheda completa.'],
            ['selector' => '[data-tour="clients-new-button"]', 'title' => 'Creare un nuovo cliente', 'text' => 'Apre il form di creazione: anagrafica. Una volta salvato, dalla scheda cliente puoi aggiungere sedi e ordini di lavoro.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    {{-- Header pagina --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-light text-ink-800">Anagrafica clienti</h2>
            <p class="mt-1 text-sm text-ink-500">
                @if ($search !== '')
                    {{ $customers->total() }} risultati per “{{ $search }}”
                    · <a href="{{ route('clients.index') }}" class="font-medium text-brand-600 hover:underline">Azzera ricerca</a>
                @else
                    {{ $customers->total() }} clienti totali · anagrafica centralizzata
                @endif
            </p>
        </div>

        @can('clients.create')
            <a
                data-tour="clients-new-button"
                href="{{ route('clients.create') }}"
                class="inline-flex items-center gap-2 self-start rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700 active:scale-[0.98]"
            >
                <x-icon name="plus" class="h-4 w-4" />
                Nuovo cliente
            </a>
        @endcan
    </div>

    {{-- Elenco clienti: tabella densa con azioni rapide a icone (stile del vecchio pannello, nel layout nuovo) --}}
    @php
        // "Manuale" ha senso solo se un plugin può importare sedi da fuori.
        $hasExtensions = $extensions->isNotEmpty();
        $sortLink = function (string $column) use ($sort, $direction) {
            $nextDirection = $sort === $column && $direction === 'asc' ? 'desc' : 'asc';

            return request()->fullUrlWithQuery(['sort' => $column, 'dir' => $nextDirection, 'page' => null]);
        };
        $sortMark = fn (string $column) => $sort === $column ? ($direction === 'asc' ? '↑' : '↓') : '↕';
        $statusStyles = ['active' => 'bg-success-50 text-success-700', 'suspended' => 'bg-warning-50 text-warning-700', 'archived' => 'bg-ink-100 text-ink-500'];
        $statusLabels = ['active' => 'Attivo', 'suspended' => 'Sospeso', 'archived' => 'Archiviato'];
        $siteStatusStyles = [
            'active' => 'bg-success-50 text-success-700', 'pending' => 'bg-ink-100 text-ink-500', 'validating' => 'bg-info-50 text-info-700',
            'provisioning' => 'bg-warning-50 text-warning-700', 'suspended' => 'bg-critical-50 text-critical-700', 'released' => 'bg-ink-100 text-ink-500', 'error' => 'bg-critical-50 text-critical-700',
        ];
        $iconButton = 'inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-white shadow-sm transition hover:brightness-110 hover:-translate-y-px';
    @endphp

    <div data-tour="clients-table" class="overflow-hidden border border-ink-200 bg-white">
        <div class="@container overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <th class="hidden px-3 py-3 @2xl:table-cell"><a href="{{ $sortLink('code') }}" class="hover:text-ink-800">Codice <span class="text-ink-400">{{ $sortMark('code') }}</span></a></th>
                        <th class="px-3 py-3"><a href="{{ $sortLink('name') }}" class="hover:text-ink-800">Intestazione <span class="text-ink-400">{{ $sortMark('name') }}</span></a></th>
                        <th class="hidden px-3 py-3 @lg:table-cell">Stato</th>
                        @if ($hasConnectivity)<th class="hidden px-3 py-3 @4xl:table-cell">Servizio / IP</th>@endif
                        <th class="hidden px-3 py-3 @3xl:table-cell"><a href="{{ $sortLink('wo') }}" class="hover:text-ink-800">WO in corso <span class="text-ink-400">{{ $sortMark('wo') }}</span></a></th>
                        @foreach ($extraColumns as $column)
                            <th class="hidden px-3 py-3 @6xl:table-cell">
                                @if ($column->sort)
                                    <a href="{{ $sortLink($column->key) }}" class="hover:text-ink-800">{{ $column->label }} <span class="text-ink-400">{{ $sortMark($column->key) }}</span></a>
                                @else
                                    {{ $column->label }}
                                @endif
                            </th>
                        @endforeach
                        <th class="px-3 py-3 text-right">Azioni</th>
                    </tr>
                </thead>
                    @forelse ($customers as $customer)
                        @php
                            $primarySite = $customer->listPrimarySite();
                            $activeService = $customer->listActiveService();
                        @endphp
                        <tbody x-data="{ open: false }" class="border-b border-ink-100">
                        <tr class="align-top hover:bg-brand-50/70">
                            <td class="hidden px-3 py-3.5 @2xl:table-cell whitespace-nowrap font-semibold tabular-nums text-ink-900">{{ $customer->code }}</td>

                            <td class="px-3 py-3.5">
                                <div class="flex items-start gap-2">
                                    @if ($customer->sites_count > 0)
                                        <button @click="open = !open" type="button" title="Mostra le sedi" class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded text-ink-400 hover:bg-ink-100 hover:text-ink-700">
                                            <x-icon name="chevron-down" class="h-4 w-4 transition-transform" x-bind:class="{ 'rotate-180': open }" />
                                        </button>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <a href="{{ route('clients.show', $customer) }}" class="font-medium text-ink-900 hover:text-brand-600 hover:underline">{{ $customer->name }}</a>
                                            @foreach ($extensions as $extension)
                                                {{ $extension->nameBadge($customer) }}
                                            @endforeach
                                        </div>
                                        <p class="max-w-[9rem] truncate @xl:max-w-[14rem] @5xl:max-w-[22rem] text-xs text-ink-500">
                                            @if ($primarySite)
                                                {{ $primarySite->fullAddress() ?? $primarySite->name }}
                                                @if ($primarySite->lat !== null && $primarySite->lng !== null) · {{ number_format((float) $primarySite->lat, 5) }}, {{ number_format((float) $primarySite->lng, 5) }} @else · <span class="text-warning-700">senza coordinate</span> @endif
                                                · {{ $customer->sites_count }} {{ $customer->sites_count === 1 ? 'sede' : 'sedi' }}
                                            @else
                                                {{ $customer->vat_number ?? '-' }}
                                            @endif
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <td class="hidden px-3 py-3.5 @lg:table-cell"><span class="zn-badge {{ $statusStyles[$customer->status] ?? 'bg-ink-100 text-ink-500' }}">{{ $statusLabels[$customer->status] ?? $customer->status }}</span></td>

                            @if ($hasConnectivity)
                            <td class="hidden px-3 py-3.5 @4xl:table-cell">
                                @if ($activeService)
                                    <p class="text-ink-700">{{ $activeService->servicePlan?->name ?? $activeService->label }}</p>
                                    @php($activeServiceIp = $activeService->isRelation('ipAssignment') ? $activeService->ipAssignment : null)
                                    <p class="font-mono text-xs text-ink-500">{{ $activeServiceIp?->ipAddress?->address ?? $activeServiceIp?->pppoe_username ?? 'IP non assegnato' }}</p>
                                @else
                                    <span class="zn-badge bg-ink-100 text-ink-500">Nessun servizio attivo</span>
                                @endif
                            </td>
                            @endif

                            <td class="hidden px-3 py-3.5 @3xl:table-cell">
                                <span title="Ordini di lavoro pianificati o in corso" class="inline-flex min-w-[1.75rem] justify-center rounded-lg border px-2 py-0.5 text-xs font-semibold {{ $customer->open_work_orders_count > 0 ? 'border-amber-300 bg-amber-50 text-amber-800' : 'border-amber-100 bg-amber-50/50 text-amber-700/70' }}">{{ $customer->open_work_orders_count }}</span>
                            </td>

                            @foreach ($extraColumns as $column)
                                <td class="hidden px-3 py-3.5 @6xl:table-cell">{{ ($column->value)($customer) ?? '-' }}</td>
                            @endforeach

                            <td class="px-3 py-3.5">
                                <div class="flex justify-end gap-1">
                                    {{-- Poche azioni di ingresso: il resto (cartelle, diagnostica, servizi per sede) vive nella scheda cliente --}}
                                    <a href="{{ route('clients.show', $customer) }}" title="Scheda cliente" aria-label="Scheda cliente" class="{{ $iconButton }} bg-sky-500"><x-icon name="info" class="h-4.5 w-4.5" /></a>
                                    @if ($primarySite)
                                        @can('work_orders.assign')
                                            <a href="{{ route('work-orders.index', ['site_id' => $primarySite->id]) }}" title="Nuovo ordine di lavoro" aria-label="Nuovo ordine di lavoro" class="{{ $iconButton }} bg-slate-900"><x-icon name="wrench" class="h-4.5 w-4.5" /></a>
                                        @endcan
                                    @endif
                                    @can('map.view')
                                        <a href="{{ route('map', ['q' => $customer->name]) }}" title="Mostra sulla mappa" aria-label="Mostra sulla mappa" class="{{ $iconButton }} bg-teal-500"><x-icon name="map" class="h-4.5 w-4.5" /></a>
                                    @endcan
                                    @can('services.control')
                                        @if ($hasTechnicalCheck)
                                            <button type="button" @click="$dispatch('technical-check-open', { name: @js($customer->name), servicesUrl: @js(route('clients.control.services', $customer)) })" title="Check tecnico" aria-label="Check tecnico" class="{{ $iconButton }} bg-violet-500"><x-icon name="check-circle" class="h-4.5 w-4.5" /></button>
                                        @endif
                                    @endcan
                                    @can('clients.edit')
                                        <a href="{{ route('clients.edit', $customer) }}" title="Modifica cliente" aria-label="Modifica cliente" class="{{ $iconButton }} bg-blue-500"><x-icon name="edit" class="h-4.5 w-4.5" /></a>
                                    @endcan
                                </div>
                            </td>
                        </tr>

                        @if ($customer->sites_count > 0)
                            <tr x-show="open" x-cloak>
                                <td colspan="{{ $columnCount }}" class="bg-ink-50/70 px-3 py-3 pl-12">
                                    <ul class="space-y-2">
                                        @foreach ($customer->sites as $site)
                                            <li class="flex flex-wrap items-center gap-3 rounded-xl bg-white px-3 py-2 shadow-sm shadow-ink-900/5">
                                                <x-icon name="map-pin" class="h-4 w-4 shrink-0 text-brand-500" />
                                                <span class="font-medium text-ink-800">{{ $site->name }}</span>
                                                <span class="zn-badge {{ $site->site_type === 'legal' ? 'bg-violet-50 text-violet-700' : 'bg-info-50 text-info-700' }}">{{ $site->site_type === 'legal' ? 'Legale' : 'Operativa' }}</span>
                                                @if ($hasExtensions && $site->isManual())<span class="zn-badge bg-violet-50 text-violet-700">Manuale</span>@endif
                                                <span class="text-xs text-ink-500">{{ collect([$site->address, $site->city, $site->province])->filter()->implode(', ') ?: '-' }}</span>
                                                @if ($site->bandwidth_down_mbps)<span class="text-xs text-ink-400">{{ $site->bandwidth_down_mbps }}/{{ $site->bandwidth_up_mbps }} Mbps</span>@endif
                                                <span class="ml-auto shrink-0 zn-badge {{ $siteStatusStyles[$site->status] ?? 'bg-ink-100 text-ink-500' }}">{{ ucfirst($site->status) }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </td>
                            </tr>
                        @endif
                        </tbody>
                    @empty
                        <tbody>
                        <tr>
                            <td colspan="{{ $columnCount }}" class="px-4 py-10 text-center text-sm text-ink-400">
                                @if ($search !== '')
                                    Nessun cliente o sede corrisponde a “{{ $search }}”.
                                @else
                                    Nessun cliente presente.
                                @endif
                            </td>
                        </tr>
                        </tbody>
                    @endforelse
            </table>
        </div>

        @if ($customers->hasPages())
            <div class="border-t border-ink-100 px-3 py-3">
                {{ $customers->links() }}
            </div>
        @endif
    </div>

@can('services.control')
    @include('clients.partials.technical-check-modal')
@endcan

@endsection
