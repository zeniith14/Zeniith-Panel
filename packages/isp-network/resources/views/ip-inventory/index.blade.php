@extends('layouts.app')

@section('title', 'IP pubblici / subnet')

@section('content')
    @php
        $labels = \App\Support\Network\InfrastructureLabels::class;
        $cards = [
            ['label' => 'Blocchi IP', 'value' => $kpis['blocks_total'], 'gradient' => 'border-t-violet-500', 'note' => 'reti registrate'],
            ['label' => 'Subnet operative', 'value' => $kpis['subnets_total'], 'gradient' => 'border-t-brand-500', 'note' => 'annunciate dai BRAS'],
            ['label' => 'IP liberi', 'value' => $kpis['ips_free'], 'gradient' => 'border-t-success-500', 'note' => 'su '.$kpis['ips_capacity'].' utilizzabili'],
            ['label' => 'IP assegnati', 'value' => $kpis['ips_assigned'], 'gradient' => 'border-t-warning-400', 'note' => 'singoli e in subnet cliente'],
        ];
        $iconButton = 'inline-flex h-8 w-8 items-center justify-center rounded-lg text-white shadow-sm transition hover:brightness-110';
        $sourceLabel = fn (?string $type) => \Modules\IspNetwork\Models\IpBlock::SOURCE_TYPES[$type ?? ""] ?? ($type ?: '-');
    @endphp

    <x-infra.page title="IP pubblici / subnet" subtitle="Blocchi, subnet operative e assegnazioni ai clienti (singolo IP o intera subnet).">
        <div class="-mt-2 mb-5 flex flex-wrap gap-2">
            @can('ipam.assign')
                <a href="{{ route('ip-inventory.assign.form') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-700"><x-icon name="plus" class="h-4 w-4" /> Assegna IP o subnet</a>
            @endcan
            @can('ip_inventory.edit')
                <a href="{{ route('ip-inventory.blocks.create') }}" class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-4 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-50">Nuovo blocco</a>
                <a href="{{ route('ip-inventory.subnets.create') }}" class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-4 py-2.5 text-sm font-medium text-ink-700 hover:bg-ink-50">Nuova subnet operativa</a>
            @endcan
        </div>

        <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ($cards as $card)
                <div class="border border-t-4 border-ink-200 bg-white p-4 {{ $card['gradient'] }}">
                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-600">{{ $card['label'] }}</p>
                    <p class="mt-2 text-3xl font-semibold leading-none text-ink-800">{{ $card['value'] }}</p>
                    <p class="mt-1 text-xs text-ink-500">{{ $card['note'] }}</p>
                </div>
            @endforeach
        </div>

        <form method="GET" action="{{ route('ip-inventory.index') }}" class="mb-6 flex flex-wrap items-center gap-2">
            <label class="relative min-w-[16rem] flex-1">
                <span class="sr-only">Cerca un IP assegnato</span>
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" />
                <input type="search" name="q" value="{{ $search }}" placeholder="Cerca per IP, subnet, annunciata da, kit, cliente o servizio" class="w-full rounded-xl border border-ink-200 bg-white py-2.5 pl-9 pr-3 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
            </label>
            <label class="flex items-center gap-2 text-sm text-ink-600"><input type="checkbox" name="storico" value="1" @checked($history) class="rounded border-ink-300"> Mostra storico rilasciati</label>
            <button class="rounded-xl bg-ink-800 px-4 py-2.5 text-sm font-semibold text-white">Cerca</button>
            @if ($search !== '' || $history)<a href="{{ route('ip-inventory.index') }}" class="text-sm text-ink-500 hover:underline">Azzera</a>@endif
        </form>

        <h3 class="mb-2 font-semibold text-ink-900">Assegnazioni di singoli IP</h3>
        <x-infra.table :headers="['IP', 'Subnet sorgente', 'Annunciata da', 'Kit', 'Servizio', 'Cliente', 'Dal giorno', 'Al giorno', 'Azioni']">
            @forelse ($singleAssignments as $row)
                @php($subnet = $row->ipAddress?->subnet)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3 font-mono font-medium text-ink-900">{{ $row->ipAddress?->address ?? '-' }}</td>
                    <td class="px-4 py-3 font-mono text-xs text-ink-600">{{ $subnet?->cidr ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $subnet?->networkAccessServer?->name ?? $subnet?->announcer ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $subnet?->kit?->code ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $row->siteAssignment?->label ?? $row->siteAssignment?->servicePlan?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-700">{{ $row->site?->customer?->name ?? '-' }}<p class="text-xs text-ink-400">{{ $row->site?->name }}</p></td>
                    <td class="px-4 py-3 text-ink-600">{{ $row->assigned_at?->format('d/m/Y') ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $row->released_at?->format('d/m/Y') ?? '—' }}</td>
                    <td class="px-4 py-3">
                        @if ($row->status !== 'released')
                            @can('ipam.assign')
                                <form method="POST" action="{{ route('ip-inventory.assignments.release', $row) }}" onsubmit="return confirm('Rilasciare l\'assegnazione?')" class="flex justify-end">@csrf<button title="Rilascia" aria-label="Rilascia" class="{{ $iconButton }} bg-amber-500"><x-icon name="refresh-cw" class="h-4 w-4" /></button></form>
                            @endcan
                        @else
                            <span class="zn-badge bg-ink-100 text-ink-500">Rilasciato</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="px-4 py-8 text-center text-ink-400">Nessun IP assegnato{{ $search !== '' ? ' per questa ricerca' : '' }}.</td></tr>
            @endforelse
        </x-infra.table>
        @if ($singleAssignments->hasPages())<div class="mt-3">{{ $singleAssignments->links() }}</div>@endif

        <h3 class="mb-2 mt-8 font-semibold text-ink-900">Assegnazioni di subnet ai clienti</h3>
        <x-infra.table :headers="['Subnet', 'Ricavata da', 'Annunciata da', 'Servizio', 'Cliente', 'Dal giorno', 'Al giorno', 'Azioni']">
            @forelse ($subnetAssignments as $row)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3 font-mono font-medium text-ink-900">{{ $row->subnet?->cidr ?? '-' }}<p class="text-xs font-sans text-ink-400">{{ $row->subnet ? $row->subnet->cidrInfo()->firstUsable().' – '.$row->subnet->cidrInfo()->lastUsable() : '' }}</p></td>
                    <td class="px-4 py-3 font-mono text-xs text-ink-600">{{ $row->subnet?->parent?->cidr ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $row->subnet?->parent?->networkAccessServer?->name ?? $row->subnet?->announcer ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $row->siteAssignment?->label ?? $row->siteAssignment?->servicePlan?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-700">{{ $row->site?->customer?->name ?? '-' }}<p class="text-xs text-ink-400">{{ $row->site?->name }}</p></td>
                    <td class="px-4 py-3 text-ink-600">{{ $row->assigned_at?->format('d/m/Y') ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $row->released_at?->format('d/m/Y') ?? '—' }}</td>
                    <td class="px-4 py-3">
                        @if ($row->status !== 'released')
                            @can('ipam.assign')
                                <form method="POST" action="{{ route('ip-inventory.assignments.release', $row) }}" onsubmit="return confirm('Rilasciare la subnet?')" class="flex justify-end">@csrf<button title="Rilascia" aria-label="Rilascia" class="{{ $iconButton }} bg-amber-500"><x-icon name="refresh-cw" class="h-4 w-4" /></button></form>
                            @endcan
                        @else
                            <span class="zn-badge bg-ink-100 text-ink-500">Rilasciata</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-ink-400">Nessuna subnet assegnata{{ $search !== '' ? ' per questa ricerca' : '' }}.</td></tr>
            @endforelse
        </x-infra.table>
        @if ($subnetAssignments->hasPages())<div class="mt-3">{{ $subnetAssignments->links() }}</div>@endif

        <h3 class="mb-2 mt-8 font-semibold text-ink-900">Subnet operative</h3>
        <x-infra.table :headers="['Subnet', 'Blocco', 'Gateway', 'Range utilizzabile', 'BRAS', 'Annunciata da', 'Kit', 'Uso', 'Azioni']">
            @forelse ($subnets as $subnet)
                @php($u = $subnetUsage[$subnet->id] ?? ['capacity' => 0, 'used' => 0, 'free' => 0, 'percent' => 0])
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3 font-mono font-medium text-ink-900">{{ $subnet->cidr }}@if ($subnet->vlan_id)<p class="font-sans text-xs text-ink-400">VLAN {{ $subnet->vlan_id }}</p>@endif</td>
                    <td class="px-4 py-3 text-ink-600">{{ $subnet->block?->name }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $subnet->gateway ?? '-' }}</td>
                    <td class="px-4 py-3 font-mono text-xs text-ink-600">{{ $subnet->cidrInfo()->firstUsable() }} – {{ $subnet->cidrInfo()->lastUsable() }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $subnet->networkAccessServer?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $subnet->announcer ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $subnet->kit?->code ?? '-' }}</td>
                    <td class="px-4 py-3 text-xs text-ink-600">{{ $u['used'] }}/{{ $u['capacity'] }} <span class="{{ $u['percent'] >= 95 ? 'text-critical-600' : ($u['percent'] >= 80 ? 'text-warning-600' : 'text-ink-400') }}">({{ $u['percent'] }}%)</span></td>
                    <td class="px-4 py-3"><x-infra.row-actions :edit="route('ip-inventory.subnets.edit', $subnet)" :delete="route('ip-inventory.subnets.destroy', $subnet)" /></td>
                </tr>
            @empty
                <tr><td colspan="9" class="px-4 py-8 text-center text-ink-400">Nessuna subnet operativa registrata.</td></tr>
            @endforelse
        </x-infra.table>

        <h3 class="mb-2 mt-8 font-semibold text-ink-900">Blocchi IP</h3>
        <x-infra.table :headers="['Nome', 'Rete', 'Origine', 'Fornitore', 'Annunciato da', 'Subnet', 'Stato', 'Azioni']">
            @forelse ($blocks as $block)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3 font-medium text-ink-900">{{ $block->name }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $block->cidr }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $sourceLabel($block->source_type) }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $block->source_name ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $block->announcer ?? '-' }}</td>
                    <td class="px-4 py-3">{{ $block->subnets_count }}</td>
                    <td class="px-4 py-3"><x-infra.status :value="$block->status" /></td>
                    <td class="px-4 py-3"><x-infra.row-actions :edit="route('ip-inventory.blocks.edit', $block)" :delete="route('ip-inventory.blocks.destroy', $block)" /></td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-ink-400">Nessun blocco registrato.</td></tr>
            @endforelse
        </x-infra.table>
    </x-infra.page>
@endsection
