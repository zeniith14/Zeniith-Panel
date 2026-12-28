@extends('layouts.app')

@section('title', 'Porte · '.$node->name)

@section('content')
    <x-infra.page :title="'Porte di '.$node->name" subtitle="Lo stato «in uso» viene impostato automaticamente quando la porta entra in un link." :back="route('infrastructure.nodes.index')" :create-route="route('infrastructure.nodes.ports.create', $node)" create-label="Nuova porta">
        <x-infra.table :headers="['Porta', 'Tipo', 'Velocità', 'VLAN', 'Stato', 'Collegata', 'Azioni']">
            @forelse ($ports as $port)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3"><p class="font-medium text-ink-900">{{ $port->name }}</p><p class="text-xs text-ink-400">{{ $port->label }}</p></td>
                    <td class="px-4 py-3">{{ \App\Support\Network\InfrastructureLabels::humanize($port->port_type) }}</td>
                    <td class="px-4 py-3">{{ $port->speed ?? '-' }}</td>
                    <td class="px-4 py-3">{{ $port->vlan ?? '-' }}</td>
                    <td class="px-4 py-3"><x-infra.status :value="$port->status" /></td>
                    <td class="px-4 py-3">{{ in_array($port->id, $occupied, true) ? 'Sì' : 'No' }}</td>
                    <td class="px-4 py-3"><x-infra.row-actions :edit="route('infrastructure.nodes.ports.edit', [$node, $port])" :delete="route('infrastructure.nodes.ports.destroy', [$node, $port])" /></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-ink-400">Nessuna porta registrata per questo apparato.</td></tr>
            @endforelse
        </x-infra.table>
    </x-infra.page>
@endsection
