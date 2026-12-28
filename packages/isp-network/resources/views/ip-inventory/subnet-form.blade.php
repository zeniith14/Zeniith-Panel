@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuova subnet operativa' : 'Modifica subnet operativa')

@section('content')
    <x-infra.page :title="$mode === 'create' ? 'Nuova subnet operativa' : 'Modifica subnet operativa'" subtitle="Rete ricavata da un blocco, da cui si assegnano IP e subnet ai clienti." :back="route('ip-inventory.index')">
        <x-infra.form-card :action="$mode === 'create' ? route('ip-inventory.subnets.store') : route('ip-inventory.subnets.update', $subnet)" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('ip-inventory.index')">
            <x-infra.field name="ip_block_id" label="Blocco" :value="$subnet->ip_block_id" :options="$blocks->mapWithKeys(fn ($block) => [$block->id => $block->name.' · '.$block->cidr])->all()" required />
            <x-infra.field name="cidr" label="Subnet (CIDR)" :value="$subnet->cidr" placeholder="203.0.113.0/29" required />
            <x-infra.field name="gateway" label="Gateway" :value="$subnet->gateway" hint="Se vuoto: primo indirizzo utilizzabile." />
            <x-infra.field name="vlan_id" label="VLAN" type="number" :value="$subnet->vlan_id" />
            <x-infra.field name="network_access_server_id" label="BRAS / NAS" :value="$subnet->network_access_server_id" :options="$brasList->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="network_kit_id" label="Kit di rete" :value="$subnet->network_kit_id" :options="$kits->mapWithKeys(fn ($kit) => [$kit->id => $kit->code.' · '.$kit->name])->all()" blank="— nessuno —" />
            <x-infra.field name="announcer" label="Annunciata da" :value="$subnet->announcer" />
            <x-infra.field name="status" label="Stato" :value="$subnet->status" :options="['free' => 'Libera', 'reserved' => 'Riservata']" />
            <x-infra.field name="description" label="Note" type="textarea" :value="$subnet->description" wide />
        </x-infra.form-card>
    </x-infra.page>
@endsection
