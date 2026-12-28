@extends('layouts.app')

@section('title', $mode === 'create' ? 'Nuovo BRAS / NAS' : 'Modifica BRAS / NAS')

@section('content')
    <x-infra.page :title="$mode === 'create' ? 'Nuovo BRAS / NAS' : 'Modifica BRAS / NAS'" :back="route('infrastructure.bras.index')">
        <x-infra.form-card :action="$mode === 'create' ? route('infrastructure.bras.store') : route('infrastructure.bras.update', $bras)" :method="$mode === 'create' ? 'POST' : 'PUT'" :cancel="route('infrastructure.bras.index')">
            <x-infra.field name="name" label="Nome" :value="$bras->name" required />
            <x-infra.field name="code" label="Codice" :value="$bras->code" hint="Se vuoto viene generato dal nome." />
            <x-infra.field name="infra_pop_id" label="POP" :value="$bras->infra_pop_id" :options="$pops->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="freeradius_server_id" label="Server FreeRADIUS" :value="$bras->freeradius_server_id" :options="$radius->pluck('name', 'id')->all()" blank="— nessuno —" />
            <x-infra.field name="device_type" label="Tipo dispositivo" :value="$bras->device_type" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\NetworkAccessServer::DEVICE_TYPES)" required />
            <x-infra.field name="status" label="Stato" :value="$bras->status" :options="\App\Support\Network\InfrastructureLabels::options(\Modules\IspNetwork\Models\InfrastructurePop::STATUSES)" required />
            <x-infra.field name="vendor" label="Vendor" :value="$bras->vendor" />
            <x-infra.field name="model" label="Modello" :value="$bras->model" />
            <x-infra.field name="hostname" label="Hostname" :value="$bras->hostname" />
            <x-infra.field name="management_ip" label="IP di gestione principale" :value="$bras->management_ip" />
            <x-infra.field name="api_port" label="Porta API" type="number" :value="$bras->api_port" hint="Vuoto = 8728 (8729 con SSL)." />
            <x-infra.field name="api_ssl" label="API con SSL" type="checkbox" :value="$bras->api_ssl" />
            <x-infra.field name="api_username" label="Utente API" :value="$bras->api_username" />
            <x-infra.field name="api_password" label="Password API" type="password" :hint="$bras->api_password ? 'Già salvata (cifrata). Lascia vuoto per non cambiarla.' : null" />
            <x-infra.field name="notes" label="Note" type="textarea" :value="$bras->notes" wide />
        </x-infra.form-card>

        @if ($mode === 'edit')
            <section class="mt-8 max-w-4xl rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
                <h3 class="font-semibold text-ink-900">IP di gestione</h3>
                <div class="mt-3 space-y-2">
                    @forelse ($bras->managementIps as $ip)
                        <div class="flex items-center justify-between rounded-xl bg-ink-50 px-4 py-2.5 text-sm">
                            <span class="font-mono">{{ $ip->management_ip }} @if ($ip->is_primary)<span class="zn-badge bg-brand-50 text-brand-700">primario</span>@endif <span class="font-sans text-ink-500">{{ $ip->label }}</span></span>
                            <x-infra.row-actions :delete="route('infrastructure.management-ips.destroy', [$bras, $ip])" />
                        </div>
                    @empty
                        <p class="text-sm text-ink-500">Nessun IP di gestione.</p>
                    @endforelse
                </div>
                @can('network.manage')
                    <form method="POST" action="{{ route('infrastructure.management-ips.store', $bras) }}" class="mt-4 grid gap-3 md:grid-cols-4">
                        @csrf
                        <input name="management_ip" required placeholder="IP" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm">
                        <input name="label" placeholder="Etichetta" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_primary" value="1"> Primario</label>
                        <button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Aggiungi IP</button>
                    </form>
                @endcan
            </section>
        @endif
    </x-infra.page>
@endsection
