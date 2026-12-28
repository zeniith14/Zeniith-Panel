@extends('layouts.app')

@section('title', 'Controllo servizi · '.$customer->name)

@section('content')
    <a href="{{ route('clients.show', $customer) }}" class="text-sm font-medium text-brand-600 hover:underline">← Scheda cliente</a>
    <div class="mb-6 mt-3">
        <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Controllo servizi</p>
        <h1 class="mt-1 text-xl font-light text-ink-800">{{ $customer->name }}</h1>
        <p class="mt-1 text-sm text-ink-500">Stato PPPoE, sessioni del mese, ping, traffico in tempo reale e check tecnico completo. Sola lettura: nessuna modifica ai servizi.</p>
    </div>

    @if (! $radiusEnabled)
        <div class="mb-5 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800">L'integrazione FreeRADIUS è disabilitata: stato PPPoE e sessioni non sono disponibili (ping e traffico dipendono dalla sessione).</div>
    @endif

    <div x-data="serviceControlPage()" class="space-y-8">
        @forelse ($sites as $site)
            <section>
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-ink-900">
                    <x-icon name="map-pin" class="h-4 w-4 text-brand-500" /> {{ $site->name }}
                    <span class="text-xs font-normal text-ink-500">{{ collect([$site->address, $site->city])->filter()->implode(', ') }}</span>
                </h2>

                <div class="space-y-4">
                    @forelse ($site->assignments as $assignment)
                        @php($username = $assignment->ipAssignment?->pppoe_username)
                        <article
                            x-data="serviceControl({
                                statusUrl: @js(route('clients.control.pppoe-status', [$customer, $assignment])),
                                sessionsUrl: @js(route('clients.control.sessions', [$customer, $assignment])),
                                pingUrl: @js(route('clients.control.ping', [$customer, $assignment])),
                                trafficUrl: @js(route('clients.control.traffic', [$customer, $assignment])),
                                hasUsername: @js(filled($username)),
                            })"
                            x-init="loadStatus()"
                            class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm shadow-ink-900/5"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 class="font-semibold text-ink-900">{{ $assignment->label ?? $assignment->service_type }}</h3>
                                    <p class="text-sm text-ink-500">
                                        {{ $assignment->servicePlan?->name }}
                                        @if ($username) · <span class="font-mono">{{ $username }}</span>@endif
                                        @if ($assignment->ipAssignment?->ipAddress) · <span class="font-mono">{{ $assignment->ipAssignment->ipAddress->address }}</span>@endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="zn-badge" :class="badgeClass()" x-text="badgeLabel()"></span>
                                    <button type="button" @click="loadStatus()" title="Aggiorna stato PPPoE" aria-label="Aggiorna stato PPPoE" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-brand-600 text-white transition hover:brightness-110"><x-icon name="refresh-cw" class="h-4 w-4" /></button>
                                    <button type="button" @click="$dispatch('technical-check-open', { name: @js($customer->name), servicesUrl: @js(route('clients.control.services', $customer)), assignmentId: {{ $assignment->id }} })" title="Check tecnico" aria-label="Check tecnico" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-brand-600 text-white transition hover:brightness-110"><x-icon name="check-circle" class="h-4 w-4" /></button>
                                    <button type="button" @click="loadSessions()" title="Sessioni del mese" aria-label="Sessioni del mese" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-green-500 text-white transition hover:brightness-110"><x-icon name="list" class="h-4 w-4" /></button>
                                    <button type="button" @click="runPing()" title="Ping dal server" aria-label="Ping dal server" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-brand-600 text-white transition hover:brightness-110"><x-icon name="signal" class="h-4 w-4" /></button>
                                    <button type="button" @click="toggleTraffic()" :class="trafficOn ? 'bg-critical-500' : 'bg-amber-500'" title="Traffico in tempo reale" aria-label="Traffico in tempo reale" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-white transition hover:brightness-110"><x-icon name="bolt" class="h-4 w-4" /></button>
                                </div>
                            </div>

                            <p x-show="status && status.message" x-text="status.message" class="mt-3 text-sm text-ink-600"></p>

                            <dl x-show="status && status.ok && status.status === 'online'" x-cloak class="mt-3 grid gap-3 text-sm sm:grid-cols-4">
                                <div><dt class="text-xs text-ink-500">IP sessione</dt><dd class="font-mono" x-text="status.framed_ip ?? '-'"></dd></div>
                                <div><dt class="text-xs text-ink-500">NAS</dt><dd class="font-mono" x-text="status.nas_ip ?? '-'"></dd></div>
                                <div><dt class="text-xs text-ink-500">Connesso dal</dt><dd x-text="status.started_at ?? '-'"></dd></div>
                                <div><dt class="text-xs text-ink-500">Durata</dt><dd x-text="duration(status.duration)"></dd></div>
                            </dl>

                            <div x-show="ping" x-cloak class="mt-4 rounded-xl px-4 py-3 text-sm" :class="ping && ping.ok ? 'bg-success-50 text-success-800' : 'bg-critical-50 text-critical-800'">
                                <p class="font-medium" x-text="ping ? (ping.message + (ping.ip ? ' · ' + ping.ip : '')) : ''"></p>
                                <p x-show="ping && ping.latency_ms !== null && ping.latency_ms !== undefined" class="text-xs" x-text="ping ? ('Latenza media ' + ping.latency_ms + ' ms · perdita ' + (ping.packet_loss ?? '?') + '%') : ''"></p>
                            </div>

                            <div x-show="traffic" x-cloak class="mt-4 rounded-xl bg-ink-50 px-4 py-3 text-sm">
                                <template x-if="traffic && traffic.ok">
                                    <div class="grid gap-3 sm:grid-cols-4">
                                        <div><p class="text-xs text-ink-500">Download</p><p class="text-lg font-semibold text-ink-900" x-text="bps(traffic.download_bps)"></p></div>
                                        <div><p class="text-xs text-ink-500">Upload</p><p class="text-lg font-semibold text-ink-900" x-text="bps(traffic.upload_bps)"></p></div>
                                        <div><p class="text-xs text-ink-500">Pacchetti/s</p><p class="font-medium" x-text="'↓ ' + pps(traffic.download_pps) + ' · ↑ ' + pps(traffic.upload_pps)"></p></div>
                                        <div><p class="text-xs text-ink-500">BRAS</p><p class="font-medium" x-text="traffic.nas + ' · ' + traffic.interface"></p></div>
                                    </div>
                                </template>
                                <p x-show="traffic && !traffic.ok" class="text-critical-700" x-text="traffic ? traffic.message : ''"></p>
                            </div>

                            <div x-show="sessions" x-cloak class="mt-4">
                                <template x-if="sessions && sessions.ok">
                                    <div>
                                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                            <p class="text-ink-600"><strong x-text="sessions.totals.count"></strong> sessioni · <strong x-text="duration(sessions.totals.duration)"></strong> · ↓ <strong x-text="bytes(sessions.totals.download)"></strong> · ↑ <strong x-text="bytes(sessions.totals.upload)"></strong> · totale <strong x-text="bytes(sessions.totals.total)"></strong></p>
                                            <a href="{{ route('clients.control.sessions.export', [$customer, $assignment]) }}" class="text-sm font-medium text-brand-600 hover:underline">Esporta CSV</a>
                                        </div>
                                        <div class="max-h-72 overflow-auto rounded-xl border border-ink-100">
                                            <table class="w-full text-left text-xs">
                                                <thead class="sticky top-0 bg-ink-100 text-ink-600"><tr><th class="px-3 py-2">Inizio</th><th class="px-3 py-2">Fine</th><th class="px-3 py-2">IP</th><th class="px-3 py-2">NAS</th><th class="px-3 py-2">Durata</th><th class="px-3 py-2">↓</th><th class="px-3 py-2">↑</th><th class="px-3 py-2">Causa</th></tr></thead>
                                                <tbody>
                                                    <template x-for="row in sessions.rows" :key="row.started_at + row.nas_ip + row.framed_ip">
                                                        <tr class="border-t border-ink-100"><td class="px-3 py-1.5" x-text="row.started_at"></td><td class="px-3 py-1.5" x-text="row.stopped_at ?? 'in corso'"></td><td class="px-3 py-1.5 font-mono" x-text="row.framed_ip ?? '-'"></td><td class="px-3 py-1.5 font-mono" x-text="row.nas_ip ?? '-'"></td><td class="px-3 py-1.5" x-text="duration(row.duration)"></td><td class="px-3 py-1.5" x-text="bytes(row.download)"></td><td class="px-3 py-1.5" x-text="bytes(row.upload)"></td><td class="px-3 py-1.5" x-text="row.terminate_cause ?? ''"></td></tr>
                                                    </template>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </template>
                                <p x-show="sessions && !sessions.ok" class="text-sm text-critical-700" x-text="sessions ? sessions.message : ''"></p>
                            </div>
                        </article>
                    @empty
                        <p class="rounded-2xl border border-dashed border-ink-200 p-6 text-center text-sm text-ink-400">Nessun servizio attivo su questa sede.</p>
                    @endforelse
                </div>
            </section>
        @empty
            <p class="rounded-2xl border border-dashed border-ink-200 p-10 text-center text-sm text-ink-400">Il cliente non ha sedi.</p>
        @endforelse
    </div>

    @include('clients.partials.technical-check-modal')

    <script>
        document.addEventListener('alpine:init', () => {
            const call = async (url, method = 'GET') => {
                const response = await fetch(url, { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                try { return await response.json(); } catch (e) { return { ok: false, message: 'Risposta non valida dal server.' }; }
            };

            Alpine.data('serviceControlPage', () => ({}));

            Alpine.data('serviceControl', (config) => ({
                ...config,
                status: null, sessions: null, ping: null, traffic: null, trafficOn: false, timer: null,

                async loadStatus() { this.status = await call(this.statusUrl); },
                async loadSessions() { this.sessions = null; this.sessions = await call(this.sessionsUrl); },
                async runPing() { this.ping = { ok: false, message: 'Ping in corso…' }; this.ping = await call(this.pingUrl, 'POST'); },
                async readTraffic() { this.traffic = await call(this.trafficUrl); },
                toggleTraffic() {
                    this.trafficOn = ! this.trafficOn;
                    clearInterval(this.timer);
                    if (this.trafficOn) { this.readTraffic(); this.timer = setInterval(() => this.readTraffic(), 5000); }
                },

                badgeLabel() {
                    if (! this.status) return 'Controllo…';
                    return { online: 'Online', offline: 'Offline', unknown: 'Stato incerto', missing_username: 'Senza PPPoE', not_configured: 'Non configurato', error: 'Errore' }[this.status.status] ?? this.status.status;
                },
                badgeClass() {
                    const s = this.status?.status;
                    return s === 'online' ? 'bg-success-50 text-success-700' : (s === 'offline' ? 'bg-critical-50 text-critical-700' : (s === 'unknown' ? 'bg-warning-50 text-warning-700' : 'bg-ink-100 text-ink-500'));
                },
                duration(seconds) {
                    seconds = Number(seconds || 0);
                    const d = Math.floor(seconds / 86400), h = Math.floor(seconds % 86400 / 3600), m = Math.floor(seconds % 3600 / 60);
                    return (d ? d + 'g ' : '') + (h ? h + 'h ' : '') + m + 'm';
                },
                bytes(value) {
                    value = Number(value || 0);
                    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
                    let i = 0;
                    while (value >= 1024 && i < units.length - 1) { value /= 1024; i++; }
                    return value.toFixed(i === 0 ? 0 : 2) + ' ' + units[i];
                },
                pps(value) { return Number(value || 0).toLocaleString('it-IT') + ' pps'; },
                bps(value) {
                    value = Number(value || 0);
                    const units = ['bit/s', 'Kbit/s', 'Mbit/s', 'Gbit/s'];
                    let i = 0;
                    while (value >= 1000 && i < units.length - 1) { value /= 1000; i++; }
                    return value.toFixed(i === 0 ? 0 : 2) + ' ' + units[i];
                },
            }));
        });
    </script>
@endsection
