@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuovo rack' : 'Modifica rack')

@section('content')
    <x-infra.page :title="$mode === 'create' ? 'Nuovo rack' : 'Modifica rack'" :back="route('infrastructure.racks.index')">
        <x-infra.form-card :action="$mode === 'create' ? route('infrastructure.racks.store') : route('infrastructure.racks.update', $rack)" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('infrastructure.racks.index')">
            <x-infra.field name="name" label="Nome" :value="$rack->name" required />
            <x-infra.field name="code" label="Codice" :value="$rack->code" />
            <x-infra.field name="infra_pop_id" label="POP" :value="$rack->infra_pop_id" :options="$pops->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="location_label" label="Posizione (sala, fila...)" :value="$rack->location_label" />
            <x-infra.field name="rack_units" label="Unità rack (U)" type="number" :value="$rack->rack_units" />
            <x-infra.field name="status" label="Stato" :value="$rack->status" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\InfrastructurePop::STATUSES)" required />
            <x-infra.field name="notes" label="Note" type="textarea" :value="$rack->notes" wide />
        </x-infra.form-card>
    </x-infra.page>
@endsection
