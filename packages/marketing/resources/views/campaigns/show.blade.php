@extends('layouts.app')

@section('title', "{$campaign->code} — {$campaign->name}")

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('marketing.campaigns.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Campagne Marketing</a>
            <h1 class="mt-1 text-xl font-semibold text-ink-900">{{ $campaign->code }} — {{ $campaign->name }}</h1>
            <p class="text-sm text-ink-500">Lista: <a href="{{ route('marketing.lists.show', $campaign->list) }}" class="text-brand-600 hover:underline">{{ $campaign->list->name }}</a> ({{ $eligibleCount }} iscritti attivi)</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="zn-badge {{ $campaign->status === 'sent' ? 'bg-success-50 text-success-700' : 'bg-ink-100 text-ink-700' }}">{{ \Modules\Marketing\Models\MarketingCampaign::STATUSES[$campaign->status] ?? $campaign->status }}</span>
            @can('marketing.send')
                @if (in_array($campaign->status, ['draft', 'scheduled'], true))
                    <form method="POST" action="{{ route('marketing.campaigns.send', $campaign) }}">
                        @csrf
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-semibold text-white hover:bg-brand-700">Invia campagna ({{ $eligibleCount }})</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>

    @include('marketing::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-5">
        <div class="rounded-xl border border-ink-100 bg-white p-3">
            <p class="text-xs uppercase text-ink-400">Inviate</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">{{ $metrics['sent'] }}</p>
        </div>
        <div class="rounded-xl border border-brand-100 bg-brand-50/40 p-3">
            <p class="text-xs uppercase text-brand-700">Aperture</p>
            <p class="mt-1 text-lg font-semibold text-brand-900">{{ $metrics['opened'] }} <span class="text-xs font-normal">({{ $metrics['open_rate'] }}%)</span></p>
        </div>
        <div class="rounded-xl border border-success-100 bg-success-50/40 p-3">
            <p class="text-xs uppercase text-success-700">Click CTA</p>
            <p class="mt-1 text-lg font-semibold text-success-900">{{ $metrics['clicked'] }} <span class="text-xs font-normal">({{ $metrics['click_rate'] }}%)</span></p>
        </div>
        <div class="rounded-xl border border-warning-100 bg-warning-50/40 p-3">
            <p class="text-xs uppercase text-warning-700">Disiscrizioni</p>
            <p class="mt-1 text-lg font-semibold text-warning-900">{{ $metrics['unsubscribed'] }}</p>
        </div>
        <div class="rounded-xl border border-critical-100 bg-critical-50/40 p-3">
            <p class="text-xs uppercase text-critical-600">Errori</p>
            <p class="mt-1 text-lg font-semibold text-critical-800">{{ $metrics['failed'] }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="rounded-2xl border border-ink-100 bg-white p-5">
                <h2 class="mb-2 text-sm font-semibold text-ink-900">Anteprima email</h2>
                <p class="mb-3 text-xs text-ink-500">Oggetto: <strong class="text-ink-800">{{ $campaign->subject }}</strong></p>
                <div class="prose prose-sm max-w-none rounded-xl border border-ink-100 bg-ink-50/50 p-4">
                    {!! $campaign->renderBodyFor('Mario Rossi', 'Azienda Esempio', 'mario@esempio.test') !!}
                    @if ($campaign->cta_url)
                        <p class="mt-4"><span class="inline-block rounded-lg bg-brand-600 px-4 py-2 text-xs font-semibold text-white">{{ $campaign->cta_label ?: 'Scopri di più' }}</span></p>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
                <div class="border-b border-ink-100 px-4 py-3">
                    <h2 class="text-sm font-semibold text-ink-900">Registro consegne</h2>
                </div>
                <table class="w-full text-xs">
                    <thead class="bg-ink-50 text-left uppercase text-ink-400">
                        <tr>
                            <th class="px-4 py-2">Destinatario</th>
                            <th class="px-4 py-2">Stato</th>
                            <th class="px-4 py-2">Apertura</th>
                            <th class="px-4 py-2">Click</th>
                            <th class="px-4 py-2">Disiscr.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($campaign->deliveries as $d)
                            <tr>
                                <td class="px-4 py-2 font-medium text-ink-800">{{ $d->email }}</td>
                                <td class="px-4 py-2">{{ $d->status === 'sent' ? 'Inviata' : 'Errore' }}</td>
                                <td class="px-4 py-2 text-ink-500">{{ $d->opened_at?->toDisplayTimezone()->format('d/m H:i') ?? '—' }}</td>
                                <td class="px-4 py-2 text-ink-500">{{ $d->clicked_at?->toDisplayTimezone()->format('d/m H:i') ?? '—' }}</td>
                                <td class="px-4 py-2 text-ink-500">{{ $d->unsubscribed_at?->toDisplayTimezone()->format('d/m H:i') ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-5 text-center text-ink-400">Nessun invio ancora effettuato.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <aside class="space-y-5">
            @if ($campaign->status === 'scheduled')
                <div class="rounded-2xl border border-warning-200 bg-warning-50 p-5 text-xs text-warning-900">
                    <p>Invio programmato il <strong>{{ $campaign->scheduled_at->format('d/m/Y H:i') }}</strong>.</p>
                    @can('marketing.send')
                        <form method="POST" action="{{ route('marketing.campaigns.unschedule', $campaign) }}" class="mt-2">
                            @csrf
                            <button type="submit" class="font-semibold underline">Annulla programmazione</button>
                        </form>
                    @endcan
                </div>
            @endif
            @can('marketing.send')
                <div class="rounded-2xl border border-ink-100 bg-white p-5">
                    <h2 class="mb-2 text-sm font-semibold text-ink-900">Invia email di prova</h2>
                    <form method="POST" action="{{ route('marketing.campaigns.test', $campaign) }}" class="space-y-2">
                        @csrf
                        <input type="email" name="test_email" value="{{ auth()->user()->email }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-xs" />
                        <button type="submit" class="w-full rounded-xl border border-brand-200 bg-brand-50 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-100">Invia test</button>
                    </form>
                </div>
            @endcan

            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-xs">
                <h2 class="mb-2 text-sm font-semibold text-ink-900">Documenti collegati</h2>
                @forelse ($linkedDocuments as $doc)
                    <a href="{{ route('documents.show', $doc) }}" class="block border-t border-ink-100 py-1.5 font-medium text-brand-600 hover:underline">{{ $doc->title }}</a>
                @empty
                    <p class="text-ink-400">Collega brochure o allegati da Documenti con codice <code>{{ $campaign->code }}</code>.</p>
                @endforelse
            </div>
        </aside>
    </div>
</div>
@endsection
