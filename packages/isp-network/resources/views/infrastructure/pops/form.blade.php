@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuovo POP' : 'Modifica POP')

@section('content')
    <x-infra.page :title="$mode === 'create' ? 'Nuovo POP' : 'Modifica POP'" :back="route('infrastructure.pops.index')">
        <x-infra.form-card :action="$mode === 'create' ? route('infrastructure.pops.store') : route('infrastructure.pops.update', $pop)" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('infrastructure.pops.index')">
            <x-infra.field name="name" label="Nome" :value="$pop->name" required />
            <x-infra.field name="slug" label="Identificativo (slug)" :value="$pop->slug" hint="Se vuoto viene generato dal nome." />
            <x-infra.field name="address" label="Indirizzo" :value="$pop->address" wide />
            <x-infra.field name="city" label="Città" :value="$pop->city" />
            <x-infra.field name="province" label="Provincia" :value="$pop->province" />
            <x-infra.field name="country" label="Paese" :value="$pop->country" />
            <x-infra.field name="status" label="Stato" :value="$pop->status" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\InfrastructurePop::STATUSES)" required />
            <x-infra.field name="latitude" label="Latitudine" :value="$pop->latitude" placeholder="40.85180" />
            <x-infra.field name="longitude" label="Longitudine" :value="$pop->longitude" placeholder="14.26812" />
            <x-infra.field name="notes" label="Note" type="textarea" :value="$pop->notes" wide />
        </x-infra.form-card>
    </x-infra.page>
@endsection
