@extends('layouts.app')

@section('title', 'Nodi infrastruttura')

@section('content')
    <x-infra.page title="Nodi infrastruttura" :subtitle="$nodes->count().' apparati · '.$activeCount.' attivi'" :create-route="route('infrastructure.nodes.create')" create-label="Nuovo nodo">
        @if ($countsByType->isNotEmpty())
            <div class="mb-4 flex flex-wrap gap-2">
                @foreach ($countsByType as $type => $count)
                    <span class="zn-badge bg-ink-100 text-ink-600">{{ \App\Support\Network\InfrastructureLabels::humanize($type) }}: {{ $count }}</span>
                @endforeach
            </div>
        @endif
        <x-infra.table :headers="['Nome', 'Tipo', 'Vendor / Modello', 'POP', 'Rack', 'IP gestione', 'Loopback', 'Porte', 'Stato', 'Azioni']">
            @forelse ($nodes as $node)
                <tr class="hover:bg-brand-50/70">
                    <td class="px-4 py-3"><p class="font-medium text-ink-900">{{ $node->name }}</p><p class="text-xs text-ink-400">{{ $node->location }}</p></td>
                    <td class="px-4 py-3">{{ \App\Support\Network\InfrastructureLabels::humanize($node->node_type) }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ collect([$node->vendor, $node->model])->filter()->implode(' ') ?: '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $node->pop?->name ?? '-' }}</td>
                    <td class="px-4 py-3 text-ink-600">{{ $node->rack?->name ?? '-' }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $node->management_ip ?? '-' }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ $node->loopback_ip ?? '-' }}</td>
                    <td class="px-4 py-3"><a href="{{ route('infrastructure.nodes.ports.index', $node) }}" class="font-medium text-brand-600 hover:underline">{{ $node->ports_count }} porte</a></td>
                    <td class="px-4 py-3"><x-infra.status :value="$node->status" /></td>
                    <td class="px-4 py-3"><x-infra.row-actions :edit="route('infrastructure.nodes.edit', $node)" :delete="route('infrastructure.nodes.destroy', $node)"><a href="{{ route('infrastructure.nodes.ports.index', $node) }}" title="Porte" aria-label="Porte" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-brand-600 text-white transition hover:brightness-110"><x-icon name="list" class="h-4 w-4" /></a></x-infra.row-actions></td>
                </tr>
            @empty
                <tr><td colspan="10" class="px-4 py-10 text-center text-ink-400">Nessun nodo registrato.</td></tr>
            @endforelse
        </x-infra.table>
    </x-infra.page>
@endsection
