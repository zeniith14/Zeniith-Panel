@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuovo nodo' : 'Modifica nodo')

@section('content')
    <x-infra.page :title="$mode === 'create' ? 'Nuovo nodo' : 'Modifica nodo'" :back="route('infrastructure.nodes.index')">
        <x-infra.form-card :action="$mode === 'create' ? route('infrastructure.nodes.store') : route('infrastructure.nodes.update', $node)" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('infrastructure.nodes.index')">
            <x-infra.field name="name" label="Nome" :value="$node->name" required />
            <x-infra.field name="slug" label="Identificativo (slug)" :value="$node->slug" hint="Se vuoto viene generato dal nome." />
            <x-infra.field name="node_type" label="Tipo" :value="$node->node_type" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\InfrastructureNode::TYPES)" required />
            <x-infra.field name="status" label="Stato" :value="$node->status" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\InfrastructurePop::STATUSES)" required />
            <x-infra.field name="infra_pop_id" label="POP" :value="$node->infra_pop_id" :options="$pops->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="infra_rack_id" label="Rack" :value="$node->infra_rack_id" :options="$racks->mapWithKeys(fn ($rack) => [$rack->id => $rack->name.($rack->pop ? ' · '.$rack->pop->name : '')])->all()" blank="— nessuno —" />
            <x-infra.field name="vendor" label="Vendor" :value="$node->vendor" placeholder="MikroTik, Huawei..." />
            <x-infra.field name="model" label="Modello" :value="$node->model" />
            <x-infra.field name="management_ip" label="IP di gestione" :value="$node->management_ip" />
            <x-infra.field name="loopback_ip" label="IP di loopback" :value="$node->loopback_ip" />
            <x-infra.field name="location" label="Posizione fisica" :value="$node->location" wide />
        </x-infra.form-card>
    </x-infra.page>
@endsection
