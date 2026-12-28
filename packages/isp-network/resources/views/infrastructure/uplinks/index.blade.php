@extends('layouts.app')

@section('title', 'Uplink')

@section('content')
    <x-infra.page title="Uplink" subtitle="Connettività verso provider e tra POP o apparati." :create-route="route('infrastructure.uplinks.create')" create-label="Nuovo uplink">
        <x-infra.table :headers="['Nome', 'Origine', 'Destinazione', 'Provider / Circuito', 'Mezzo', 'Capacità', 'Stato', 'Azioni']">
            @forelse ($uplinks as $uplink)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3 font-medium text-ink-900">{{ $uplink->name }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $uplink->sourceNode?->name ?? $uplink->sourcePop?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $uplink->targetNode?->name ?? $uplink->targetPop?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ collect([$uplink->provider, $uplink->circuit_code])->filter()->implode(' · ') ?: '-' }}</td>
                    <td class="px-4 py-3">{{ $uplink->medium ?? '-' }}</td>
                    <td class="px-4 py-3">{{ $uplink->capacity_mbps ? $uplink->capacity_mbps.' Mbps' : '-' }}</td>
                    <td class="px-4 py-3"><x-infra.status :value="$uplink->status" /></td>
                    <td class="px-4 py-3"><x-infra.row-actions :edit="route('infrastructure.uplinks.edit', $uplink)" :delete="route('infrastructure.uplinks.destroy', $uplink)" /></td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-10 text-center text-ink-400">Nessun uplink registrato.</td></tr>
            @endforelse
        </x-infra.table>
    </x-infra.page>
@endsection
