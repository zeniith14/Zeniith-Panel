{{--
    Modale "Check tecnico": elenco dei servizi del cliente (per sede) con pulsante Test e, per il
    servizio scelto, i riquadri A stato PPPoE, B traffico live, C ping, D Radius, E Zabbix.
    Si apre con l'evento window "technical-check-open" ({ name, servicesUrl, assignmentId? }).
--}}
<div x-data="technicalCheck()" @technical-check-open.window="open($event.detail)" @keydown.escape.window="close()">
    <template x-teleport="body">
        <div x-show="isOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/50 p-4">
            <div @click.outside="close()" class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-xl">
                <div class="flex items-start justify-between gap-3 border-b border-ink-100 px-6 py-4">
                    <div>
                        <p class="text-xs text-ink-500">Check tecnico cliente</p>
                        <h3 class="text-lg font-semibold text-ink-900" x-text="customerName"></h3>
                    </div>
                    <button type="button" @click="close()" class="rounded-lg bg-ink-900 px-3 py-1.5 text-sm font-medium text-white">Chiudi</button>
                </div>

                <div class="space-y-5 overflow-auto p-6">
                    <p x-show="loadingServices" class="text-sm text-ink-500">Caricamento servizi…</p>
                    <p x-show="servicesError" x-text="servicesError" class="text-sm text-critical-700"></p>
                    <p x-show="sites && sites.length === 0" class="rounded-xl border border-dashed border-ink-200 p-6 text-center text-sm text-ink-400">Il cliente non ha servizi attivi da controllare.</p>

                    <template x-for="site in (sites || [])" :key="site.id">
                        <section class="overflow-hidden rounded-xl border border-ink-100">
                            <div class="px-4 py-3">
                                <p class="font-semibold text-ink-900" x-text="site.name"></p>
                                <p class="text-xs text-ink-500" x-text="site.address"></p>
                            </div>
                            <table class="w-full text-left text-sm">
                                <thead class="bg-ink-100 text-xs text-ink-600"><tr><th class="px-4 py-2">Servizio</th><th class="px-4 py-2">Tipo</th><th class="px-4 py-2">PPPoE / Username</th><th class="px-4 py-2">IP</th><th class="px-4 py-2 text-right">Test</th></tr></thead>
                                <tbody>
                                    <template x-for="service in site.services" :key="service.id">
                                        <tr class="border-t border-ink-100" :class="selected && selected.id === service.id ? 'bg-brand-50/50' : ''">
                                            <td class="px-4 py-2 font-medium text-ink-900" x-text="service.name"></td>
                                            <td class="px-4 py-2"><span class="zn-badge bg-violet-50 text-violet-700" x-text="service.plan || service.type"></span></td>
                                            <td class="px-4 py-2 font-mono text-xs" x-text="service.username || '—'"></td>
                                            <td class="px-4 py-2 font-mono text-xs" x-text="service.ip || '—'"></td>
                                            <td class="px-4 py-2 text-right">
                                                <button type="button" @click="test(service)" :disabled="! service.username" :title="service.username ? 'Esegui il check tecnico' : 'Il servizio non ha una username PPPoE'" aria-label="Esegui il check tecnico" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-ink-200 text-ink-700 transition hover:bg-ink-50 disabled:cursor-not-allowed disabled:opacity-40">→</button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </section>
                    </template>

                    <div x-show="selected" x-cloak class="space-y-3">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">Check tecnico · <span class="normal-case" x-text="selected ? (selected.name + ' · ' + (selected.username || '')) : ''"></span></p>
                            <button type="button" @click="test(selected)" class="rounded-lg border border-ink-200 px-3 py-1.5 text-sm font-medium text-ink-700 hover:bg-ink-50">Riesegui</button>
                        </div>
                        <p x-show="checking" class="text-sm text-ink-500">Check in corso… (il ping dal BRAS richiede qualche secondo)</p>
                        <p x-show="check && ! check.ok" x-text="check ? check.message : ''" class="rounded-xl bg-critical-50 px-4 py-3 text-sm text-critical-800"></p>

                        <div x-show="check && check.ok" class="grid gap-4 md:grid-cols-2">
                            <section class="rounded-xl border border-ink-100 p-4 text-sm">
                                <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">A. Stato PPPoE <span class="zn-badge" :class="tone(check?.pppoe.status === 'online' ? 'ok' : (check?.pppoe.status === 'offline' ? 'off' : 'warn'))" x-text="check?.pppoe.status === 'online' ? 'Online' : (check?.pppoe.status === 'offline' ? 'Offline' : 'Attenzione')"></span></h4>
                                <dl class="grid grid-cols-[9rem_1fr] gap-y-1">
                                    <dt class="text-ink-500">Fonte</dt><dd x-text="check?.pppoe.source === 'bras' ? 'BRAS ' + (check.nas.name ?? '') : 'FreeRADIUS'"></dd>
                                    <dt class="text-ink-500">Username</dt><dd class="font-mono" x-text="check?.username"></dd>
                                    <dt class="text-ink-500">IP sessione</dt><dd class="font-mono" x-text="check?.pppoe.address ?? '—'"></dd>
                                    <dt class="text-ink-500">Caller-id / MAC</dt><dd class="font-mono" x-text="check?.pppoe.caller_id ?? '—'"></dd>
                                    <dt class="text-ink-500">Uptime</dt><dd x-text="check?.pppoe.uptime ?? '—'"></dd>
                                    <dt class="text-ink-500">Servizio</dt><dd x-text="check?.pppoe.service ?? '—'"></dd>
                                    <dt class="text-ink-500">BRAS interrogato</dt><dd class="font-mono" x-text="check?.nas.ip ?? '—'"></dd>
                                </dl>
                                <p class="mt-2 text-ink-600" x-text="check?.pppoe.message ?? ''"></p>
                            </section>

                            <section class="rounded-xl border border-ink-100 p-4 text-sm">
                                <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">
                                    <span>B. Traffico live</span>
                                    <span class="flex items-center gap-2">
                                        <button type="button" @click="toggleLive()" class="rounded-md border px-2 py-0.5 text-xs font-medium" :class="liveOn ? 'border-critical-200 bg-critical-50 text-critical-700' : 'border-ink-200 text-ink-700 hover:bg-ink-50'" x-text="liveOn ? 'Ferma' : 'Live'"></button>
                                        <span class="zn-badge" :class="tone(check?.traffic.ok ? 'ok' : 'warn')" x-text="check?.traffic.ok ? 'OK' : 'Attenzione'"></span>
                                    </span>
                                </h4>
                                <dl class="grid grid-cols-[9rem_1fr] gap-y-1">
                                    <dt class="text-ink-500">Interfaccia</dt><dd class="font-mono" x-text="check?.traffic.interface ?? '—'"></dd>
                                    <dt class="text-ink-500">Download</dt><dd x-text="check?.traffic.ok ? bps(check.traffic.download_bps) : '—'"></dd>
                                    <dt class="text-ink-500">Upload</dt><dd x-text="check?.traffic.ok ? bps(check.traffic.upload_bps) : '—'"></dd>
                                    <dt class="text-ink-500">Pacchetti/s</dt><dd x-text="check?.traffic.ok ? ('↓ ' + pps(check.traffic.download_pps) + ' · ↑ ' + pps(check.traffic.upload_pps)) : '—'"></dd>
                                    <dt class="text-ink-500">Ultimo aggiornamento</dt><dd x-text="trafficAt ?? '—'"></dd>
                                </dl>
                                <p class="mt-2 text-ink-600" x-text="check?.traffic.message ?? ''"></p>
                            </section>

                            <section class="rounded-xl border border-ink-100 p-4 text-sm">
                                <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">C. Ping IP connettività <span class="zn-badge" :class="tone(check?.ping.ok ? 'ok' : 'warn')" x-text="check?.ping.ok ? 'OK' : 'Attenzione'"></span></h4>
                                <dl class="grid grid-cols-[9rem_1fr] gap-y-1">
                                    <dt class="text-ink-500">Eseguito da</dt><dd x-text="check?.ping.source === 'bras' ? 'BRAS ' + (check.nas.name ?? '') : 'Server'"></dd>
                                    <dt class="text-ink-500">Target</dt><dd class="font-mono" x-text="check?.ping.ip ?? '—'"></dd>
                                    <dt class="text-ink-500">Pacchetti</dt><dd x-text="check?.ping.sent !== undefined ? (check.ping.received + ' / ' + check.ping.sent) : '—'"></dd>
                                    <dt class="text-ink-500">Perdita</dt><dd x-text="check?.ping.packet_loss != null ? check.ping.packet_loss + '%' : '—'"></dd>
                                    <dt class="text-ink-500">Latenza min/media/max</dt><dd x-text="check?.ping.avg_ms != null ? (check.ping.min_ms + ' / ' + check.ping.avg_ms + ' / ' + check.ping.max_ms + ' ms') : (check?.ping.latency_ms != null ? check.ping.latency_ms + ' ms (media)' : '—')"></dd>
                                </dl>
                                <p class="mt-2 text-ink-600" x-text="check?.ping.message ?? ''"></p>
                            </section>

                            <section class="rounded-xl border border-ink-100 p-4 text-sm">
                                <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">D. Radius <span class="zn-badge" :class="tone(check?.radius.ok ? 'ok' : 'warn')" x-text="check?.radius.ok ? 'OK' : 'Attenzione'"></span></h4>
                                <dl class="grid grid-cols-[9rem_1fr] gap-y-1">
                                    <dt class="text-ink-500">Stato</dt><dd x-text="check?.radius.status ?? '—'"></dd>
                                    <dt class="text-ink-500">IP (Framed-IP)</dt><dd class="font-mono" x-text="check?.radius.framed_ip ?? '—'"></dd>
                                    <dt class="text-ink-500">NAS</dt><dd class="font-mono" x-text="check?.radius.nas_ip ?? '—'"></dd>
                                    <dt class="text-ink-500">Sessione dal</dt><dd x-text="check?.radius.started_at ?? '—'"></dd>
                                </dl>
                                <p class="mt-2 text-ink-600" x-text="check?.radius.message ?? ''"></p>
                            </section>

                            <section x-show="zabbix && zabbix.is_configured !== false" x-cloak class="rounded-xl border border-ink-100 p-4 text-sm md:col-span-2">
                                <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">E. Zabbix <span class="zn-badge" :class="tone(zabbix?.status === 'online' ? 'ok' : (zabbix?.status === 'offline' ? 'off' : 'warn'))" x-text="zabbix ? ({ online: 'Online', offline: 'Offline' }[zabbix.status] ?? 'Attenzione') : 'Caricamento…'"></span></h4>
                                <p class="text-ink-600" x-text="zabbix ? zabbix.message : 'Lettura da Zabbix in corso…'"></p>
                                <dl x-show="zabbixRows().length" class="mt-2 grid grid-cols-[14rem_1fr] gap-y-1">
                                    <template x-for="row in zabbixRows()" :key="row.name">
                                        <div class="contents"><dt class="truncate text-ink-500" x-text="row.name"></dt><dd x-text="row.value"></dd></div>
                                    </template>
                                </dl>
                            </section>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        const csrf = () => document.querySelector('meta[name=csrf-token]').content;
        const call = async (url, method = 'GET') => {
            try {
                const response = await fetch(url, { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() } });
                return await response.json();
            } catch (e) {
                return { ok: false, message: 'Risposta non valida dal server.' };
            }
        };

        Alpine.data('technicalCheck', () => ({
            isOpen: false, customerName: '', servicesUrl: null, sites: null, loadingServices: false, servicesError: null,
            selected: null, check: null, checking: false, zabbix: null,
            liveOn: false, liveToken: 0, liveTimer: null, trafficAt: null,

            async open(detail) {
                this.reset();
                this.isOpen = true;
                this.customerName = detail.name;
                this.servicesUrl = detail.servicesUrl;
                this.loadingServices = true;
                const data = await call(this.servicesUrl);
                this.loadingServices = false;
                if (! data.sites) { this.servicesError = data.message || 'Impossibile leggere i servizi del cliente.'; return; }
                this.sites = data.sites;
                if (detail.assignmentId) {
                    const service = data.sites.flatMap((site) => site.services).find((s) => s.id === detail.assignmentId);
                    if (service && service.username) { this.test(service); }
                }
            },
            close() { this.isOpen = false; this.stopLive(); },
            reset() { this.stopLive(); this.sites = null; this.selected = null; this.check = null; this.zabbix = null; this.servicesError = null; this.trafficAt = null; },

            async test(service) {
                if (! service) return;
                this.stopLive();
                this.selected = service; this.check = null; this.zabbix = null; this.trafficAt = null; this.checking = true;
                const current = service;
                const result = await call(service.check_url, 'POST');
                if (this.selected !== current) return;
                this.check = result; this.checking = false;
                if (result.traffic) { this.trafficAt = this.now(); }
                // Zabbix a parte: un Zabbix lento non deve trattenere il resto del check.
                const zabbix = await call(service.zabbix_url);
                if (this.selected === current) { this.zabbix = zabbix; }
            },

            toggleLive() { this.liveOn ? this.stopLive() : this.startLive(); },
            startLive() { this.liveOn = true; const token = ++this.liveToken; this.pollLive(token); },
            stopLive() { this.liveOn = false; this.liveToken++; clearTimeout(this.liveTimer); },
            // Una richiesta alla volta: la successiva parte solo a risposta arrivata.
            async pollLive(token) {
                if (token !== this.liveToken || ! this.selected) return;
                const traffic = await call(this.selected.traffic_url);
                if (token !== this.liveToken) return;
                if (this.check) { this.check.traffic = traffic; this.trafficAt = this.now(); }
                this.liveTimer = setTimeout(() => this.pollLive(token), 3000);
            },

            zabbixRows() {
                if (! this.zabbix || ! this.zabbix.ok) return [];
                const line = (item) => ({ name: item.name, value: (item.human || '—') + (item.updated_at ? ' · ' + item.updated_at : '') + (item.stale ? ' (non aggiornato)' : '') });
                return [...(this.zabbix.state ? [line(this.zabbix.state)] : []), ...(this.zabbix.traffic || []).map(line)];
            },
            now() { return new Date().toLocaleTimeString('it-IT'); },
            tone(kind) { return { ok: 'bg-success-50 text-success-700', off: 'bg-critical-50 text-critical-700', warn: 'bg-warning-50 text-warning-700' }[kind]; },
            bps(value) {
                value = Number(value || 0);
                const units = ['bit/s', 'Kbit/s', 'Mbit/s', 'Gbit/s'];
                let i = 0;
                while (value >= 1000 && i < units.length - 1) { value /= 1000; i++; }
                return value.toFixed(i === 0 ? 0 : 2) + ' ' + units[i];
            },
            pps(value) { return Number(value || 0).toLocaleString('it-IT') + ' pps'; },
        }));
    });
</script>
