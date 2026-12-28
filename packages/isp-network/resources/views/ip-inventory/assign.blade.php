@extends('layouts.app')

@section('title', 'Assegna IP o subnet')

@section('content')
    <x-infra.page title="Assegna IP o subnet" subtitle="Scegli il servizio del cliente e la subnet operativa da cui prelevare." :back="route('ip-inventory.index')">
        <form method="POST" action="{{ route('ip-inventory.assign') }}" x-data="{ kind: @js(old('kind', 'ip')) }" class="max-w-4xl space-y-5 rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
            @csrf
            <div class="flex gap-6 text-sm">
                <label class="flex items-center gap-2"><input type="radio" name="kind" value="ip" x-model="kind"> Singolo IP</label>
                <label class="flex items-center gap-2"><input type="radio" name="kind" value="subnet" x-model="kind"> Subnet intera</label>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <x-infra.field name="site_assignment_id" label="Servizio del cliente" :options="$services->mapWithKeys(fn ($service) => [$service->id => ($service->site?->customer?->name ?? '?').' · '.($service->label ?? $service->service_type).' (#'.$service->id.')'])->all()" blank="— scegli —" required />
                <x-infra.field name="ip_subnet_id" label="Subnet operativa" :options="$subnets->mapWithKeys(function ($subnet) use ($usage) { $u = $usage[$subnet->id] ?? ['free' => 0]; return [$subnet->id => $subnet->cidr.' · '.$u['free'].' liberi']; })->all()" blank="— scegli —" required />

                <div x-show="kind === 'ip'" class="contents">
                    <x-infra.field name="ip" label="Indirizzo (facoltativo)" placeholder="vuoto = primo libero" />
                    <x-infra.field name="connection_type" label="Tipo connessione" value="static_ip" :options="['static_ip' => 'IP statico', 'pppoe' => 'PPPoE', 'dhcp' => 'DHCP']" />
                </div>
                <div x-show="kind === 'subnet'" x-cloak class="contents">
                    <x-infra.field name="prefix" label="Dimensione subnet" :options="['30' => '/30 (2 IP)', '29' => '/29 (6 IP)', '28' => '/28 (14 IP)', '27' => '/27 (30 IP)', '26' => '/26 (62 IP)', '25' => '/25 (126 IP)', '24' => '/24 (254 IP)']" blank="— scegli —" />
                    <x-infra.field name="network" label="Rete (facoltativa)" placeholder="vuoto = primo blocco libero" hint="Deve essere allineata alla dimensione scelta." />
                </div>
            </div>

            <div class="flex items-center gap-3 border-t border-ink-100 pt-4">
                <button class="inline-flex rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white">Assegna</button>
                <a href="{{ route('ip-inventory.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</a>
            </div>
        </form>
    </x-infra.page>
@endsection
