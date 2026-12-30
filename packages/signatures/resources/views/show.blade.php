@extends('layouts.app')

@section('title', "Firma {$signatureRequest->code}")

@section('content')
@php
    $eff = $signatureRequest->effectiveStatus();
    $statusColors = [
        'pending' => 'bg-warning-50 text-warning-700',
        'partially_signed' => 'bg-brand-50 text-brand-700',
        'completed' => 'bg-success-50 text-success-700',
        'declined' => 'bg-critical-50 text-critical-700',
        'cancelled' => 'bg-ink-100 text-ink-500',
        'expired' => 'bg-critical-50 text-critical-600',
    ];
@endphp
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('signatures.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Firme elettroniche</a>
            <div class="mt-1 flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl font-semibold text-ink-900">{{ $signatureRequest->code }} — {{ $signatureRequest->title }}</h1>
                <span class="zn-badge {{ $statusColors[$eff] ?? 'bg-ink-100 text-ink-600' }}">{{ \Modules\Signatures\Models\SignatureRequest::STATUSES[$eff] ?? $eff }}</span>
            </div>
            <p class="mt-1 text-xs text-ink-500">
                Documento: <a href="{{ route('documents.show', $signatureRequest->document) }}" class="font-medium text-brand-600 hover:underline">{{ $signatureRequest->document->title }}</a>
                @if ($signatureRequest->customer) · Cliente: <a href="{{ route('clients.show', $signatureRequest->customer) }}" class="text-brand-600 hover:underline">{{ $signatureRequest->customer->name }}</a>@endif
                · Ordine: {{ $signatureRequest->signing_order === 'sequential' ? 'Sequenziale' : 'Parallelo' }}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($signatureRequest->status === 'completed')
                <a href="{{ route('signatures.certificate', $signatureRequest) }}" target="_blank" class="rounded-xl bg-success-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-success-700">
                    Scarica certificato PDF
                </a>
                @if ($signatureRequest->certificateDocument)
                    <a href="{{ route('documents.show', $signatureRequest->certificateDocument) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-xs font-semibold text-ink-700 hover:bg-ink-50">
                        Apri in Documenti
                    </a>
                @endif
            @endif
            @can('signatures.manage')
                @if ($signatureRequest->isOpen())
                    <form method="POST" action="{{ route('signatures.cancel', $signatureRequest) }}">
                        @csrf
                        <button type="submit" class="rounded-xl border border-critical-200 bg-white px-3 py-2 text-xs font-semibold text-critical-700 hover:bg-critical-50">Annulla richiesta</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    @if (session('signing_links'))
        <div class="mb-5 rounded-2xl border border-warning-200 bg-warning-50 p-4 text-sm text-warning-900">
            <p class="font-semibold">Link di firma generati (mostrati solo ora per sicurezza):</p>
            <ul class="mt-2 space-y-1.5 text-xs">
                @foreach (session('signing_links') as $link)
                    <li>
                        <strong>{{ $link['name'] }}</strong> ({{ $link['email'] }}):
                        <code class="mt-0.5 block select-all break-all rounded-lg bg-white px-2.5 py-1.5 text-ink-800">{{ $link['url'] }}</code>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <div class="rounded-2xl border border-ink-100 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-ink-900">Firmatari</h2>
                <div class="divide-y divide-ink-100">
                    @foreach ($signatureRequest->signers as $signer)
                        <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                            <div>
                                <p class="font-medium text-ink-900">
                                    {{ $signer->position }}. {{ $signer->name }}
                                    @if ($signer->role_label)<span class="ml-1 text-xs font-normal text-ink-500">({{ $signer->role_label }})</span>@endif
                                </p>
                                <p class="text-xs text-ink-500">{{ $signer->email }}</p>
                                @if ($signer->signed_at)
                                    <p class="mt-1 text-xs text-success-700">Firmato il {{ $signer->signed_at->toDisplayTimezone()->format('d/m/Y H:i') }} · IP {{ $signer->signer_ip }} ({{ $signer->signature_type === 'drawn' ? 'disegnata' : 'digitata' }})</p>
                                @elseif ($signer->declined_at)
                                    <p class="mt-1 text-xs text-critical-700">Rifiutato il {{ $signer->declined_at->toDisplayTimezone()->format('d/m/Y H:i') }}: {{ $signer->decline_reason }}</p>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="zn-badge {{ $signer->status === 'signed' ? 'bg-success-50 text-success-700' : ($signer->status === 'declined' ? 'bg-critical-50 text-critical-700' : 'bg-warning-50 text-warning-700') }}">
                                    {{ \Modules\Signatures\Models\SignatureSigner::STATUSES[$signer->status] ?? $signer->status }}
                                </span>
                                @can('signatures.manage')
                                    @if ($signatureRequest->isOpen() && $signer->status === 'pending')
                                        <form method="POST" action="{{ route('signatures.remind', [$signatureRequest, $signer]) }}">
                                            @csrf
                                            <button type="submit" class="rounded-lg border border-ink-200 px-2.5 py-1 text-xs font-medium text-ink-700 hover:bg-ink-50">Sollecita</button>
                                        </form>
                                    @endif
                                @endcan
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="rounded-2xl border border-ink-100 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-ink-900">Registro probatorio (Audit trail)</h2>
                <ol class="space-y-2.5 text-xs">
                    @foreach ($signatureRequest->events as $event)
                        <li class="flex flex-wrap justify-between gap-2 border-l-2 border-brand-200 pl-3">
                            <div>
                                <p class="font-medium text-ink-800">{{ \Modules\Signatures\Models\SignatureEvent::LABELS[$event->event] ?? $event->event }}</p>
                                <p class="text-ink-500">{{ $event->actor }}@if ($event->ip_address) · IP {{ $event->ip_address }}@endif</p>
                            </div>
                            <span class="text-ink-400">{{ $event->occurred_at->toDisplayTimezone()->format('d/m/Y H:i:s') }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        <div class="space-y-5">
            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-xs">
                <h2 class="mb-2 text-sm font-semibold text-ink-900">Integrità e metadati</h2>
                <dl class="space-y-2 text-ink-600">
                    <div>
                        <dt class="text-ink-400">Impronta SHA-256 originale</dt>
                        <dd class="mt-0.5 break-all font-mono text-[11px] text-ink-800">{{ $signatureRequest->original_sha256 ?? 'Non disponibile' }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-400">Scadenza richiesta</dt>
                        <dd class="font-medium text-ink-800">{{ $signatureRequest->expires_at?->toDisplayTimezone()->format('d/m/Y H:i') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-400">Creata da</dt>
                        <dd class="font-medium text-ink-800">{{ $signatureRequest->creator?->name ?? 'Sistema' }}</dd>
                    </div>
                    @if ($signatureRequest->completed_at)
                        <div>
                            <dt class="text-ink-400">Completata il</dt>
                            <dd class="font-medium text-success-700">{{ $signatureRequest->completed_at->toDisplayTimezone()->format('d/m/Y H:i') }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
        </div>
    </div>
</div>
@endsection
