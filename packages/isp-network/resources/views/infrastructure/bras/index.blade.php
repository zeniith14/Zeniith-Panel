@extends('layouts.app')

@section('title', 'BRAS / NAS')

@section('content')
    <x-infra.page title="BRAS / NAS" subtitle="Apparati di accesso, credenziali API, IP di gestione e kit di rete." :create-route="route('infrastructure.bras.create')" create-label="Nuovo BRAS / NAS">

        <div x-data="{ results: {}, busy: {}, async test(id, url) {
                this.busy[id] = true;
                try {
                    const response = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
                    this.results[id] = await response.json();
                } catch (e) { this.results[id] = { success: false, message: 'Richiesta non riuscita.' }; }
                this.busy[id] = false;
            } }">
            <x-infra.table :headers="['Nome', 'POP', 'Dispositivo', 'IP gestione', 'API', 'Subnet', 'Stato', 'Azioni']">
                @forelse ($brasList as $bras)
                    <tr class="align-top hover:bg-brand-50/70">
                        <td class="px-4 py-3"><p class="font-medium text-ink-900">{{ $bras->name }}</p><p class="font-mono text-xs text-ink-400">{{ $bras->code }}</p></td>
                        <td class="px-4 py-3 text-ink-600">{{ $bras->pop?->name ?? '-' }}</td>
                        <td class="px-4 py-3 text-ink-600">{{ \App\Support\Network\InfrastructureLabels::humanize($bras->device_type) }}<p class="text-xs text-ink-400">{{ collect([$bras->vendor, $bras->model])->filter()->implode(' ') }}</p></td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $bras->managementIps->pluck('management_ip')->join(', ') ?: ($bras->management_ip ?? '-') }}</td>
                        <td class="px-4 py-3 text-xs text-ink-600">{{ $bras->api_username ? $bras->api_username.'@:'.($bras->api_port ?: ($bras->api_ssl ? 8729 : 8728)) : 'non configurata' }}
                            <template x-if="results[{{ $bras->id }}]"><p class="mt-1 rounded px-2 py-1" :class="results[{{ $bras->id }}].success ? 'bg-success-50 text-success-700' : 'bg-critical-50 text-critical-700'" x-text="results[{{ $bras->id }}].success ? ('OK · ' + (results[{{ $bras->id }}].data.identity ?? '') + ' · RouterOS ' + (results[{{ $bras->id }}].data.version ?? '?')) : results[{{ $bras->id }}].message"></p></template></td>
                        <td class="px-4 py-3">{{ $bras->subnets_count }}</td>
                        <td class="px-4 py-3"><x-infra.status :value="$bras->status" /></td>
                        <td class="px-4 py-3">
                            <x-infra.row-actions :edit="route('infrastructure.bras.edit', $bras)" :delete="route('infrastructure.bras.destroy', $bras)">
                                <button type="button" title="Prova connessione API" aria-label="Prova connessione API" @click="test({{ $bras->id }}, @js(route('infrastructure.bras.test-connection', $bras)))" :disabled="busy[{{ $bras->id }}]" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-brand-600 text-white transition hover:brightness-110 disabled:opacity-50"><x-icon name="signal" class="h-4 w-4" /></button>
                                <form method="POST" action="{{ route('infrastructure.bras.toggle', $bras) }}">@csrf<button title="Attiva / manutenzione" aria-label="Attiva / manutenzione" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-amber-500 text-white transition hover:brightness-110"><x-icon name="refresh-cw" class="h-4 w-4" /></button></form>
                            </x-infra.row-actions>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-10 text-center text-ink-400">Nessun BRAS / NAS registrato.</td></tr>
                @endforelse
            </x-infra.table>
        </div>

        <section class="mt-8 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm shadow-ink-900/5">
            <h3 class="font-semibold text-ink-900">Kit di rete</h3>
            <p class="mb-4 text-sm text-ink-500">Raggruppamenti di subnet per provider.</p>
            @can('network.manage')
                <form method="POST" action="{{ route('infrastructure.kits.store') }}" class="mb-4 grid gap-3 rounded-xl bg-ink-50 p-4 md:grid-cols-4">
                    @csrf
                    <input name="provider" required placeholder="Provider" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm">
                    <input name="code" required placeholder="Codice" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm">
                    <input name="name" required placeholder="Nome" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm">
                    <button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Aggiungi kit</button>
                </form>
            @endcan
            <div class="space-y-2">
                @forelse ($kits as $kit)
                    <div class="flex items-center justify-between rounded-xl bg-ink-50 px-4 py-3 text-sm">
                        <span class="font-medium">{{ $kit->code }} · {{ $kit->name }} ({{ $kit->provider }}) · {{ $kit->subnets_count }} subnet</span>
                        <x-infra.row-actions :delete="route('infrastructure.kits.destroy', $kit)" />
                    </div>
                @empty
                    <p class="text-sm text-ink-500">Nessun kit.</p>
                @endforelse
            </div>
        </section>
    </x-infra.page>
@endsection
