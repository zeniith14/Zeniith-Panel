@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuovo uplink' : 'Modifica uplink')

@section('content')
    <x-infra.page :title="$mode === 'create' ? 'Nuovo uplink' : 'Modifica uplink'" :back="route('infrastructure.uplinks.index')">
        <x-infra.form-card :action="$mode === 'create' ? route('infrastructure.uplinks.store') : route('infrastructure.uplinks.update', $uplink)" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('infrastructure.uplinks.index')">
            <x-infra.field name="name" label="Nome" :value="$uplink->name" required />
            <x-infra.field name="status" label="Stato" :value="$uplink->status" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\InfrastructurePop::STATUSES)" required />
            <x-infra.field name="source_pop_id" label="POP di origine" :value="$uplink->source_pop_id" :options="$pops->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="target_pop_id" label="POP di destinazione" :value="$uplink->target_pop_id" :options="$pops->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="source_node_id" label="Apparato di origine" :value="$uplink->source_node_id" :options="$nodes->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="target_node_id" label="Apparato di destinazione" :value="$uplink->target_node_id" :options="$nodes->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="provider" label="Provider" :value="$uplink->provider" />
            <x-infra.field name="circuit_code" label="Codice circuito" :value="$uplink->circuit_code" />
            <x-infra.field name="medium" label="Mezzo" :value="$uplink->medium" placeholder="fibra, radio, ethernet..." />
            <x-infra.field name="capacity_mbps" label="Capacità (Mbps)" type="number" :value="$uplink->capacity_mbps" />
            <x-infra.field name="notes" label="Note" type="textarea" :value="$uplink->notes" wide />
        </x-infra.form-card>
    </x-infra.page>
@endsection
