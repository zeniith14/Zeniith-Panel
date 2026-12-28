@extends('layouts.app')

@section('title', 'Servizi '.$site->name)

@section('content')
    <a href="{{ route('clients.show', $customer) }}" class="text-sm font-medium text-brand-600">← Torna al cliente</a>
    <div class="mt-4 flex items-center justify-between">
        <div><h2 class="text-xl font-light text-ink-800">Servizi: {{ $site->name }}</h2><p class="text-sm text-ink-500">{{ $customer->name }}</p></div>
    </div>
    @if (session('pppoe_credentials'))
        <div class="mt-4 rounded-xl border border-warning-200 bg-warning-50 p-4 text-sm text-warning-800">Credenziali PPPoE create — copiale ora: <code>{{ session('pppoe_credentials.username') }}</code> / <code>{{ session('pppoe_credentials.password') }}</code></div>
    @endif
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @can('services.manage')
            <form method="POST" action="{{ route('customer-services.store', [$customer, $site]) }}" class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
                @csrf
                <h3 class="font-semibold text-ink-900">Nuovo servizio</h3>
                <div class="mt-4 grid gap-3">
                    <select name="service_plan_id" required class="rounded-xl border border-ink-200 p-2.5"><option value="">Piano tariffario</option>@foreach($servicePlans as $plan)<option value="{{ $plan->id }}">{{ $plan->name }} — {{ $plan->service_type }}</option>@endforeach</select>
                    <input name="label" value="{{ old('label') }}" placeholder="Etichetta commerciale" class="rounded-xl border border-ink-200 p-2.5">
                    <select name="connection_type" required class="rounded-xl border border-ink-200 p-2.5"><option value="pppoe">PPPoE</option><option value="static_ip">IP statico</option><option value="dhcp">DHCP</option></select>
                    <select name="ip_subnet_id" class="rounded-xl border border-ink-200 p-2.5"><option value="">Subnet operativa (facoltativa)</option>@foreach($ipSubnets as $ipSubnet)<option value="{{ $ipSubnet->id }}">{{ $ipSubnet->cidr }} · {{ $ipUsage[$ipSubnet->id]['free'] ?? 0 }} liberi</option>@endforeach</select>
                    <input name="ip" placeholder="IP specifico (vuoto = primo libero)" value="{{ old('ip') }}" class="rounded-xl border border-ink-200 p-2.5">
                    <input name="vlan_id" type="number" min="1" max="4094" placeholder="VLAN (facoltativa)" class="rounded-xl border border-ink-200 p-2.5">
                    <select name="asset_assignment_id" class="rounded-xl border border-ink-200 p-2.5"><option value="">Apparato installato (facoltativo)</option>@foreach($assetAssignments as $assetAssignment)<option value="{{ $assetAssignment->id }}">{{ $assetAssignment->asset->profile->label ?? $assetAssignment->asset->serial_number }}</option>@endforeach</select>
                    <textarea name="notes" placeholder="Note" class="rounded-xl border border-ink-200 p-2.5"></textarea>
                    <button class="rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Crea servizio</button>
                </div>
            </form>
            <form method="POST" action="{{ route('customer-services.plans.store', [$customer, $site]) }}" class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
                @csrf
                <h3 class="font-semibold text-ink-900">Nuovo piano tariffario</h3>
                <div class="mt-4 grid gap-3"><input name="name" required placeholder="Nome piano" class="rounded-xl border border-ink-200 p-2.5"><select name="service_type" class="rounded-xl border border-ink-200 p-2.5">@foreach(['FTTH','FWA','STATIC_IP','VOIP','BACKUP_4G','HOSTING'] as $type)<option>{{ $type }}</option>@endforeach</select><input name="bandwidth_down_mbps" type="number" placeholder="Download Mbps" class="rounded-xl border border-ink-200 p-2.5"><input name="bandwidth_up_mbps" type="number" placeholder="Upload Mbps" class="rounded-xl border border-ink-200 p-2.5"><input name="monthly_price" type="number" step="0.01" placeholder="Canone mensile" class="rounded-xl border border-ink-200 p-2.5"><button class="rounded-xl border border-brand-300 px-4 py-2.5 font-semibold text-brand-700">Salva piano</button></div>
            </form>
        @endcan
    </div>
    <div class="mt-6 space-y-4">
        @forelse ($site->assignments as $assignment)
            <div class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="font-semibold text-ink-900">{{ $assignment->label ?? $assignment->service_type }}</h3>
                        <p class="text-sm text-ink-500">{{ $assignment->servicePlan?->name }} · {{ $assignment->ipAssignment?->connection_type }} · VLAN {{ $assignment->vlan_id ?? '—' }}</p>
                    </div>
                    <span class="zn-badge bg-ink-100 text-ink-700">{{ $assignment->status }}</span>
                </div>

                <div class="mt-4 flex flex-wrap gap-4">
                    @can('documents.view')
                        <a href="{{ route('contracts.index', [$customer, $site, $assignment]) }}" class="text-sm font-medium text-brand-600">Contratti →</a>
                    @endcan
                    @can('services.credentials_view')
                        @if ($assignment->ipAssignment?->connection_type === 'pppoe')
                            <a class="text-sm font-medium text-brand-600" href="{{ route('customer-services.credentials', [$customer, $site, $assignment]) }}">Vedi credenziali PPPoE</a>
                        @endif
                    @endcan
                </div>

                @can('services.manage')
                    <form method="POST" action="{{ route('customer-services.transition', [$customer, $site, $assignment]) }}" class="mt-4 flex flex-wrap gap-2">
                        @csrf
                        <select name="status" class="rounded-lg border border-ink-200 p-2 text-sm">
                            @foreach (['validating', 'provisioning', 'active', 'suspended', 'released', 'error', 'pending'] as $status)
                                <option value="{{ $status }}">{{ $status }}</option>
                            @endforeach
                        </select>
                        <input name="reason" placeholder="Motivazione" class="rounded-lg border border-ink-200 p-2 text-sm">
                        <button class="rounded-lg bg-ink-800 px-3 py-2 text-sm font-medium text-white">Aggiorna stato</button>
                    </form>
                @endcan
            </div>
        @empty
            <p class="text-sm text-ink-500">Nessun servizio.</p>
        @endforelse
    </div>
@endsection
