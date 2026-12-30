<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>Certificato di Firma — {{ $signatureRequest->code }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1e293b; margin: 0; padding: 22px; }
        h1 { font-size: 17px; color: #0f172a; margin: 0 0 4px; }
        h2 { font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: #334155; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; margin: 18px 0 8px; }
        .box { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 12px; background: #f8fafc; margin-bottom: 12px; }
        .mono { font-family: DejaVu Sans Mono, monospace; font-size: 9px; word-break: break-all; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border-bottom: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; font-size: 9px; text-transform: uppercase; color: #475569; }
        .sig-typed { font-family: DejaVu Serif, serif; font-style: italic; font-size: 16px; color: #0f172a; }
    </style>
</head>
<body>
    <h1>Certificato di Firma Elettronica</h1>
    <div style="color: #64748b; font-size: 9.5px; margin-bottom: 14px;">
        Codice richiesta: <strong>{{ $signatureRequest->code }}</strong> · Completata il {{ $signatureRequest->completed_at?->toDisplayTimezone()->format('d/m/Y H:i:s') }}
    </div>

    <div class="box">
        <div><strong>Documento:</strong> {{ $signatureRequest->title }}</div>
        @if ($signatureRequest->document?->number)
            <div><strong>Numero documento:</strong> {{ $signatureRequest->document->number }}</div>
        @endif
        @if ($signatureRequest->customer)
            <div><strong>Cliente:</strong> {{ $signatureRequest->customer->name }}</div>
        @endif
        @if ($signatureRequest->original_sha256)
            <div style="margin-top: 4px;"><strong>Impronta SHA-256 originale:</strong> <span class="mono">{{ $signatureRequest->original_sha256 }}</span></div>
        @endif
    </div>

    <h2>Firmatari</h2>
    <table>
        <thead>
            <tr>
                <th>Firmatario</th>
                <th>Data e IP</th>
                <th>Firma</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($signatureRequest->signers as $signer)
                <tr>
                    <td>
                        <strong>{{ $signer->name }}</strong><br>
                        {{ $signer->email }}
                        @if ($signer->role_label)<br><em>{{ $signer->role_label }}</em>@endif
                    </td>
                    <td>
                        {{ $signer->signed_at?->toDisplayTimezone()->format('d/m/Y H:i:s') }}<br>
                        IP: {{ $signer->signer_ip ?? '-' }}
                    </td>
                    <td>
                        @if ($signer->signature_type === 'drawn' && str_starts_with((string) $signer->signature_data, 'data:image/png;base64,'))
                            <img src="{{ $signer->signature_data }}" alt="Firma" style="max-height: 46px; max-width: 170px;" />
                        @else
                            <div class="sig-typed">{{ $signer->signature_data }}</div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Registro eventi (Audit trail)</h2>
    <table>
        <thead>
            <tr>
                <th>Data e ora</th>
                <th>Evento</th>
                <th>Attore / IP</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($signatureRequest->events as $event)
                <tr>
                    <td>{{ $event->occurred_at->toDisplayTimezone()->format('d/m/Y H:i:s') }}</td>
                    <td>{{ \Modules\Signatures\Models\SignatureEvent::LABELS[$event->event] ?? $event->event }}</td>
                    <td>{{ $event->actor }}@if ($event->ip_address) ({{ $event->ip_address }})@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
