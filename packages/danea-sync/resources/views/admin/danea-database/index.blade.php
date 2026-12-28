@extends('layouts.app')

@section('title', 'Database Danea')

@section('content')
@php
    $booleanFields = [
        'is_customer',
        'is_supplier',
        'default_withholding_tax',
        'send_documents_by_email',
        'temporary_deleted',
    ];
    $formatValue = function (string $field, mixed $value) use ($booleanFields): string {
        if (in_array($field, $booleanFields, true)) {
            return $value ? 'Sì' : 'No';
        }

        if ($value instanceof DateTimeInterface) {
            $localizedValue = str_ends_with($field, '_at')
                ? $value->copy()->timezone('Europe/Rome')
                : $value;

            return $localizedValue->format($localizedValue->format('H:i:s') === '00:00:00' ? 'd/m/Y' : 'd/m/Y H:i:s');
        }

        return filled($value) ? (string) $value : '-';
    };
@endphp

<div
    class="space-y-6"
    @if ($pendingCommand)
        x-data
        x-init="setTimeout(() => window.location.reload(), 10000)"
    @endif
>
    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Sistema</p>
            <h1 class="mt-1 text-xl font-light text-ink-800">Database Danea</h1>
            <p class="mt-1 max-w-2xl text-sm text-ink-500">
                Replica centralizzata e in sola lettura dell’anagrafica importata da Danea Easyfatt.
            </p>
        </div>

        <div class="flex flex-col gap-3 rounded-2xl bg-white p-4 border border-ink-200 sm:min-w-[360px] sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-ink-400">Ultimo aggiornamento</p>
                <p class="mt-1 font-semibold text-ink-900" data-last-danea-sync>
                    {{ $lastSync?->completed_at?->timezone('Europe/Rome')->format('d/m/Y H:i:s') ?? 'Mai eseguito' }}
                </p>
                @if ($pendingCommand)
                    <p class="mt-1 text-xs font-medium text-warning-600">Richiesta in attesa del PC Danea…</p>
                @else
                    <p class="mt-1 text-xs text-ink-400">Aggiornamento automatico ogni 60 secondi</p>
                @endif
            </div>

            <form method="POST" action="{{ route('system.danea-database.sync') }}">
                @csrf
                <button
                    type="submit"
                    @disabled($pendingCommand)
                    class="inline-flex w-full items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition sm:w-auto {{ $pendingCommand ? 'cursor-wait bg-warning-50 text-warning-700' : 'bg-brand-600 text-white hover:bg-brand-700' }}"
                >
                    <x-icon name="refresh-cw" class="h-4 w-4 {{ $pendingCommand ? 'animate-spin' : '' }}" />
                    {{ $pendingCommand ? 'In aggiornamento' : 'Aggiorna ora' }}
                </button>
            </form>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="rounded-2xl bg-white p-5 border border-ink-200">
            <p class="text-sm font-medium text-ink-500">Profili importati</p>
            <p class="mt-2 text-2xl font-bold text-ink-900">{{ $profileCount }}</p>
        </div>
        <div class="rounded-2xl bg-white p-5 border border-ink-200">
            <p class="text-sm font-medium text-ink-500">Connettività Zeniith</p>
            <p class="mt-2 flex items-center gap-2 text-2xl font-bold text-ink-900">
                <span class="h-2.5 w-2.5 rounded-full bg-success-500 shadow-[0_0_0_4px_rgb(16_185_129_/_0.14)]"></span>
                {{ $connectivityCount }}
            </p>
        </div>
        <div class="rounded-2xl bg-white p-5 border border-ink-200">
            <p class="text-sm font-medium text-ink-500">Sedi importate</p>
            <p class="mt-2 text-2xl font-bold text-ink-900">{{ $siteCount }}</p>
        </div>
        <div class="rounded-2xl bg-white p-5 border border-ink-200">
            <p class="text-sm font-medium text-ink-500">Contatti importati</p>
            <p class="mt-2 text-2xl font-bold text-ink-900">{{ $contactCount }}</p>
        </div>
        <div class="rounded-2xl bg-white p-5 border border-ink-200">
            <p class="text-sm font-medium text-ink-500">Esclusi nell’ultimo ciclo</p>
            <p class="mt-2 text-2xl font-bold text-ink-900">{{ $lastSync?->excluded_count ?? 0 }}</p>
        </div>
    </div>

    <div class="rounded-2xl bg-white border border-ink-200">
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 md:flex-row md:items-center md:justify-between">
            <div>
                <h2 class="font-semibold text-ink-900">Anagrafica completa importata</h2>
                <p class="mt-0.5 text-xs text-ink-500">Apri “Tutti i campi” per vedere ogni colonna ricevuta da Danea.</p>
            </div>
            <form method="GET" action="{{ route('system.danea-database.index') }}" class="flex w-full gap-2 md:w-auto">
                <input
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Nome, codice, P.IVA, email…"
                    class="min-w-0 flex-1 rounded-xl border-ink-200 text-sm focus:border-brand-500 focus:ring-brand-500 md:w-72"
                >
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">Cerca</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[980px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr>
                        <th class="px-4 py-3">Codice Danea</th>
                        <th class="px-4 py-3">Cliente</th>
                        <th class="px-4 py-3">Località</th>
                        <th class="px-4 py-3">Contatti</th>
                        <th class="px-4 py-3">Libero 1</th>
                        <th class="px-4 py-3">Sincronizzato</th>
                        <th class="px-4 py-3 text-right">Dettagli</th>
                    </tr>
                </thead>
                @forelse ($profiles as $profile)
                    <tbody x-data="{ open: false }" class="border-b border-ink-100 last:border-b-0">
                        <tr class="align-top hover:bg-brand-50/70">
                            <td class="px-4 py-3.5 font-mono text-xs font-semibold text-ink-700">{{ $profile->danea_code }}</td>
                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-ink-900">{{ $profile->name }}</span>
                                    @if ($profile->customer !== null && (\Modules\DaneaSync\Support\DaneaLink::of($profile->customer)?->data['connectivity'] ?? false))
                                        <span title="Connettività Zeniith attiva" class="h-2.5 w-2.5 shrink-0 rounded-full bg-success-500 shadow-[0_0_0_4px_rgb(16_185_129_/_0.14)]"></span>
                                    @endif
                                </div>
                                <p class="mt-0.5 text-xs text-ink-400">ID locale {{ $profile->customer_id }} · ID Danea {{ $profile->danea_internal_id }}</p>
                            </td>
                            <td class="px-4 py-3.5 text-ink-600">
                                <p>{{ $profile->city ?: '-' }}{{ $profile->province ? ' ('.$profile->province.')' : '' }}</p>
                                <p class="mt-0.5 text-xs text-ink-400">{{ $profile->address ?: '-' }}</p>
                            </td>
                            <td class="px-4 py-3.5 text-ink-600">
                                <p>{{ $profile->email ?: '-' }}</p>
                                <p class="mt-0.5 text-xs text-ink-400">{{ $profile->phone ?: ($profile->mobile ?: '-') }}</p>
                            </td>
                            <td class="px-4 py-3.5">
                                <span class="zn-badge {{ strtoupper((string) $profile->extra1) === 'ZENIITH' ? 'bg-success-50 text-success-700' : 'bg-ink-100 text-ink-500' }}">
                                    {{ $profile->extra1 ?: 'VUOTO' }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-xs text-ink-500">{{ $profile->source_synced_at?->timezone('Europe/Rome')->format('d/m/Y H:i:s') ?? '-' }}</td>
                            <td class="px-4 py-3.5 text-right">
                                <button @click="open = !open" type="button" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-brand-600 hover:bg-brand-50">
                                    <span x-text="open ? 'Chiudi' : 'Tutti i campi'">Tutti i campi</span>
                                </button>
                            </td>
                        </tr>
                        <tr x-show="open" x-cloak class="bg-ink-50/60">
                            <td colspan="7" class="px-5 py-5">
                                <div class="space-y-5">
                                    @foreach ($fieldGroups as $groupLabel => $fields)
                                        <section>
                                            <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-ink-400">{{ $groupLabel }}</h3>
                                            <dl class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                                @foreach ($fields as $field => $label)
                                                    <div class="rounded-xl bg-white px-3 py-2.5 ring-1 ring-ink-100">
                                                        <dt class="text-[11px] font-medium uppercase tracking-wide text-ink-400">{{ $label }}</dt>
                                                        <dd class="mt-1 break-words text-sm text-ink-800">{{ $formatValue($field, $profile->{$field}) }}</dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                        </section>
                                    @endforeach

                                    <section>
                                        <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-ink-400">Sedi e destinazioni</h3>
                                        <div class="space-y-3">
                                            @forelse ($profile->customer?->sites ?? collect() as $site)
                                                <div class="rounded-xl bg-white p-4 ring-1 ring-ink-100">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="font-semibold text-ink-900">{{ $site->name }}</span>
                                                        <span class="zn-badge {{ $site->site_type === 'legal' ? 'bg-violet-50 text-violet-700' : 'bg-info-50 text-info-700' }}">
                                                            {{ $site->site_type === 'legal' ? 'Legale' : 'Operativa' }}
                                                        </span>
                                                        <span class="text-xs text-ink-400">{{ collect([$site->address, $site->postal_code, $site->city, $site->province])->filter()->implode(', ') ?: '-' }}</span>
                                                    </div>

                                                    <dl class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                                        @foreach (\Modules\DaneaSync\Support\DaneaLink::of($site)?->data['fields'] ?? [] as $field => $value)
                                                            <div class="rounded-lg bg-ink-50/70 px-3 py-2">
                                                                <dt class="text-[11px] font-medium text-ink-400">{{ $field }}</dt>
                                                                <dd class="mt-1 break-words text-sm text-ink-800">{{ $formatValue((string) $field, $value) }}</dd>
                                                            </div>
                                                        @endforeach
                                                    </dl>
                                                </div>
                                            @empty
                                                <p class="rounded-xl border border-dashed border-ink-200 px-4 py-5 text-sm text-ink-400">Le sedi saranno disponibili dal prossimo aggiornamento del demone Danea.</p>
                                            @endforelse
                                        </div>
                                    </section>

                                    <section>
                                        <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-ink-400">Contatti Danea</h3>
                                        <div class="space-y-3">
                                            @forelse ($profile->customer?->daneaContacts ?? collect() as $contact)
                                                <div class="rounded-xl bg-white p-4 ring-1 ring-ink-100">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="font-semibold text-ink-900">{{ $contact->name ?: 'Contatto senza nome' }}</span>
                                                        @if ($contact->is_admin_reference)
                                                            <span class="rounded-full bg-warning-50 px-2 py-0.5 text-[11px] font-semibold text-warning-700">Riferimento amministrativo</span>
                                                        @endif
                                                        <span class="text-xs text-ink-400">{{ $contact->email ?: ($contact->phone ?: '-') }}</span>
                                                    </div>

                                                    <dl class="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                                        @foreach ($contact->danea_data as $field => $value)
                                                            <div class="rounded-lg bg-ink-50/70 px-3 py-2">
                                                                <dt class="text-[11px] font-medium text-ink-400">{{ $field }}</dt>
                                                                <dd class="mt-1 break-words text-sm text-ink-800">{{ $formatValue((string) $field, $value) }}</dd>
                                                            </div>
                                                        @endforeach
                                                    </dl>
                                                </div>
                                            @empty
                                                <p class="rounded-xl border border-dashed border-ink-200 px-4 py-5 text-sm text-ink-400">Nessun contatto aggiuntivo presente in TContatti.</p>
                                            @endforelse
                                        </div>
                                    </section>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody>
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center text-ink-400">Nessun profilo Danea trovato.</td>
                        </tr>
                    </tbody>
                @endforelse
            </table>
        </div>

        @if ($profiles->hasPages())
            <div class="border-t border-ink-100 px-4 py-3">{{ $profiles->links() }}</div>
        @endif
    </div>
</div>
@endsection
