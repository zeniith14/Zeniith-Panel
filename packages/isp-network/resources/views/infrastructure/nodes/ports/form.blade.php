@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuova porta' : 'Modifica porta')

@section('content')
    <x-infra.page :title="($mode === 'create' ? 'Nuova porta' : 'Modifica porta').' · '.$node->name" :back="route('infrastructure.nodes.ports.index', $node)">
        <x-infra.form-card :action="$mode === 'create' ? route('infrastructure.nodes.ports.store', $node) : route('infrastructure.nodes.ports.update', [$node, $port])" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('infrastructure.nodes.ports.index', $node)">
            <x-infra.field name="name" label="Nome porta" :value="$port->name" placeholder="ether1, sfp-sfpplus1..." required />
            <x-infra.field name="label" label="Etichetta" :value="$port->label" />
            <x-infra.field name="port_type" label="Tipo" :value="$port->port_type" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\InfrastructureNodePort::TYPES)" required />
            <x-infra.field name="status" label="Stato" :value="$port->status" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\InfrastructureNodePort::STATUSES)" required />
            <x-infra.field name="speed" label="Velocità" :value="$port->speed" placeholder="1 Gbps" />
            <x-infra.field name="vlan" label="VLAN" :value="$port->vlan" />
            <x-infra.field name="description" label="Descrizione" type="textarea" :value="$port->description" wide />
        </x-infra.form-card>
    </x-infra.page>
@endsection
