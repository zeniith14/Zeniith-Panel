@extends('layouts.app')

@section('title', 'POP')

@section('content')
    <x-infra.page title="POP" subtitle="Sedi fisiche della rete: indirizzo, coordinate e apparati installati." :create-route="route('infrastructure.pops.create')" create-label="Nuovo POP">
        <x-infra.table :headers="['Nome', 'Indirizzo', 'Rack', 'Nodi', 'BRAS', 'Stato', 'Azioni']">
            @forelse ($pops as $pop)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3"><p class="font-medium text-ink-900">{{ $pop->name }}</p><p class="font-mono text-xs text-ink-400">{{ $pop->slug }}</p></td>
                    <td class="px-4 py-3 text-ink-600">{{ collect([$pop->address, $pop->city, $pop->province])->filter()->implode(', ') ?: '-' }}
                        @if ($pop->latitude !== null)<p class="text-xs text-ink-400">{{ number_format((float) $pop->latitude, 5) }}, {{ number_format((float) $pop->longitude, 5) }}</p>@endif</td>
                    <td class="px-4 py-3">{{ $pop->racks_count }}</td>
                    <td class="px-4 py-3">{{ $pop->nodes_count }}</td>
                    <td class="px-4 py-3">{{ $pop->network_access_servers_count }}</td>
                    <td class="px-4 py-3"><x-infra.status :value="$pop->status" /></td>
                    <td class="px-4 py-3"><x-infra.row-actions :edit="route('infrastructure.pops.edit', $pop)" :delete="route('infrastructure.pops.destroy', $pop)" /></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-ink-400">Nessun POP registrato.</td></tr>
            @endforelse
        </x-infra.table>
    </x-infra.page>
@endsection
