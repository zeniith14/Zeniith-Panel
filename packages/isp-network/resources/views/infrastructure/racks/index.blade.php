@extends('layouts.app')

@section('title', 'Rack')

@section('content')
    <x-infra.page title="Rack" subtitle="Armadi installati nei POP e apparati che contengono." :create-route="route('infrastructure.racks.create')" create-label="Nuovo rack">
        <x-infra.table :headers="['Nome', 'POP', 'Posizione', 'Unità', 'Apparati', 'Stato', 'Azioni']">
            @forelse ($racks as $rack)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3"><p class="font-medium text-ink-900">{{ $rack->name }}</p><p class="font-mono text-xs text-ink-400">{{ $rack->code }}</p></td>
                    <td class="px-4 py-3 text-ink-600">{{ $rack->pop?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $rack->location_label ?? '-' }}</td>
                    <td class="px-4 py-3">{{ $rack->rack_units ? $rack->rack_units.' U' : '-' }}</td>
                    <td class="px-4 py-3">{{ $rack->nodes_count }}</td>
                    <td class="px-4 py-3"><x-infra.status :value="$rack->status" /></td>
                    <td class="px-4 py-3"><x-infra.row-actions :edit="route('infrastructure.racks.edit', $rack)" :delete="route('infrastructure.racks.destroy', $rack)" /></td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-ink-400">Nessun rack registrato.</td></tr>
            @endforelse
        </x-infra.table>
    </x-infra.page>
@endsection
