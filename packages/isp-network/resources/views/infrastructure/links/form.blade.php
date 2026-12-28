@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuovo link' : 'Modifica link')

@php
    $labels = \App\Support\Network\InfrastructureLabels::class;
    $portOptions = $ports->mapWithKeys(fn ($port) => [$port->id => ($port->node?->name ?? '?').' · '.$port->name.' ('.$labels::humanize($port->port_type).', '.$labels::status($port->status)[0].')'])->all();
@endphp

@section('content')
    <x-infra.page :title="$mode === 'create' ? 'Nuovo link' : 'Modifica link'" subtitle="Scegli le porte: gli apparati si ricavano da soli. Senza porte indica i due apparati." :back="route('infrastructure.links.index')">
        <x-infra.form-card :action="$mode === 'create' ? route('infrastructure.links.store') : route('infrastructure.links.update', $link)" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('infrastructure.links.index')">
            <x-infra.field name="source_port_id" label="Porta di origine" :value="$link->source_port_id" :options="$portOptions" blank="— nessuna —" />
            <x-infra.field name="target_port_id" label="Porta di destinazione" :value="$link->target_port_id" :options="$portOptions" blank="— nessuna —" />
            <x-infra.field name="source_node_id" label="Apparato di origine" :value="$link->source_node_id" :options="$nodes->pluck('name', 'id')->all()" blank="— dalla porta —" />
            <x-infra.field name="target_node_id" label="Apparato di destinazione" :value="$link->target_node_id" :options="$nodes->pluck('name', 'id')->all()" blank="— dalla porta —" />
            <x-infra.field name="link_type" label="Tipo di link" :value="$link->link_type" :options="$labels::options(\Modules\IspNetwork\Models\InfrastructureLink::LINK_TYPES)" required />
            <x-infra.field name="status" label="Stato" :value="$link->status" :options="$labels::options(\Modules\IspNetwork\Models\InfrastructureLink::STATUSES)" required />
            <x-infra.field name="access_type" label="Tipo di accesso" :value="$link->access_type" :options="$labels::options(\Modules\IspNetwork\Models\InfrastructureLink::ACCESS_TYPES)" blank="—" />
            <x-infra.field name="relationship_role" label="Ruolo" :value="$link->relationship_role" :options="$labels::options(\Modules\IspNetwork\Models\InfrastructureLink::ROLES)" blank="—" />
            <x-infra.field name="topology_tier" label="Livello topologico" :value="$link->topology_tier" :options="$labels::options(\Modules\IspNetwork\Models\InfrastructureLink::TIERS)" blank="—" />
            <x-infra.field name="propagation_domain" label="Dominio di propagazione" :value="$link->propagation_domain" :options="$labels::options(\Modules\IspNetwork\Models\InfrastructureLink::DOMAINS)" blank="—" />
            <x-infra.field name="capacity" label="Capacità" :value="$link->capacity" placeholder="10 Gbps" />
            <x-infra.field name="medium" label="Mezzo" :value="$link->medium" />
            <x-infra.field name="vlan" label="VLAN" :value="$link->vlan" />
            <x-infra.field name="is_customer_edge" label="Estremità verso il cliente" type="checkbox" :value="$link->is_customer_edge" />
            <x-infra.field name="description" label="Descrizione" type="textarea" :value="$link->description" wide />
        </x-infra.form-card>
    </x-infra.page>
@endsection
