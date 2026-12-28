@extends('layouts.app')

@section('title', 'Link topologia')

@section('content')
    <x-infra.page title="Link topologia" subtitle="Collegamenti tra porte degli apparati. Una porta può stare in un solo link." :create-route="route('infrastructure.links.create')" create-label="Nuovo link">
        <x-infra.table :headers="['Origine', 'Destinazione', 'Tipo', 'Ruolo / Livello', 'Capacità', 'VLAN', 'Stato', 'Azioni']">
            @forelse ($links as $link)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3"><p class="font-medium text-ink-900">{{ $link->sourceNode?->name ?? '-' }}</p><p class="font-mono text-xs text-ink-400">{{ $link->sourcePort?->name }}</p></td>
                    <td class="px-4 py-3"><p class="font-medium text-ink-900">{{ $link->targetNode?->name ?? '-' }}</p><p class="font-mono text-xs text-ink-400">{{ $link->targetPort?->name }}</p></td>
                    <td class="px-4 py-3">{{ \App\Support\Network\InfrastructureLabels::humanize($link->link_type) }}@if ($link->access_type)<p class="text-xs text-ink-400">{{ \App\Support\Network\InfrastructureLabels::humanize($link->access_type) }}</p>@endif</td>
                    <td class="px-4 py-3 text-ink-600">{{ \App\Support\Network\InfrastructureLabels::humanize($link->relationship_role) }}<p class="text-xs text-ink-400">{{ \App\Support\Network\InfrastructureLabels::humanize($link->topology_tier) }}</p></td>
                    <td class="px-4 py-3">{{ $link->capacity ?? '-' }}</td>
                    <td class="px-4 py-3">{{ $link->vlan ?? '-' }}</td>
                    <td class="px-4 py-3"><x-infra.status :value="$link->status" /></td>
                    <td class="px-4 py-3"><x-infra.row-actions :edit="route('infrastructure.links.edit', $link)" :delete="route('infrastructure.links.destroy', $link)" /></td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-10 text-center text-ink-400">Nessun link registrato.</td></tr>
            @endforelse
        </x-infra.table>
    </x-infra.page>
@endsection
