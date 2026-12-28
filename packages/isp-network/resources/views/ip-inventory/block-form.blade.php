@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuovo blocco IP' : 'Modifica blocco IP')

@section('content')
    <x-infra.page :title="$mode === 'create' ? 'Nuovo blocco IP' : 'Modifica blocco IP'" :back="route('ip-inventory.index')">
        <x-infra.form-card :action="$mode === 'create' ? route('ip-inventory.blocks.store') : route('ip-inventory.blocks.update', $block)" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('ip-inventory.index')">
            <x-infra.field name="name" label="Nome" :value="$block->name" required />
            <x-infra.field name="cidr" label="Rete (CIDR)" :value="$block->cidr" placeholder="203.0.113.0/22" required />
            <x-infra.field name="type" label="Tipo" :value="$block->type" :options="['public' => 'Pubblico', 'cgnat' => 'CGNAT', 'private' => 'Privato']" required />
            <x-infra.field name="status" label="Stato" :value="$block->status" :options="\App\Support\Network\InfrastructureLabels::options(['active', 'planned', 'retired'])" required />
            <x-infra.field name="source_type" label="Origine" :value="$block->source_type" :options="\Modules\IspNetwork\Models\IpBlock::SOURCE_TYPES" blank="—" />
            <x-infra.field name="source_name" label="Fornitore" :value="$block->source_name" />
            <x-infra.field name="announcer" label="Annunciato da" :value="$block->announcer" hint="AS o apparato che annuncia il blocco." />
            <x-infra.field name="access_kit" label="Kit di accesso" :value="$block->access_kit" />
            <x-infra.field name="description" label="Note" type="textarea" :value="$block->description" wide />
        </x-infra.form-card>
    </x-infra.page>
@endsection
