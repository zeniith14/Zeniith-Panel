<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8" />
    <title>Rapporto di intervento #{{ $workOrder->id }}</title>
    <style>
        /* DomPDF ha un supporto CSS limitato (niente flexbox/grid affidabili):
           il layout usa tabelle e float, non le utility Tailwind della UI. */
        @page {
            margin: 28px 36px;
        }

        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            font-size: 11px;
            color: #262a41; /* ink-800 */
        }

        .header-table {
            width: 100%;
            border-bottom: 2px solid #1f66f2; /* brand-500 */
            padding-bottom: 12px;
            margin-bottom: 18px;
        }

        .logo-box {
            width: 42px;
            height: 42px;
            background: linear-gradient(135deg, #4b8fff, #144fd1);
            border-radius: 10px;
            color: #ffffff;
            text-align: center;
            font-weight: bold;
            font-size: 16px;
            line-height: 42px;
        }

        .company-name {
            font-size: 16px;
            font-weight: bold;
            color: #171a2b;
        }

        .company-sub {
            font-size: 9px;
            color: #666d8c;
        }

        .doc-title {
            font-size: 10px;
            color: #8a90ab;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .doc-number {
            font-size: 14px;
            font-weight: bold;
            color: #1f66f2;
        }

        .section-title {
            font-size: 11px;
            font-weight: bold;
            color: #171a2b;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            border-bottom: 1px solid #eceef4;
            padding-bottom: 4px;
            margin-bottom: 8px;
            margin-top: 20px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
        }
        .info-table td {
            padding: 3px 0;
            vertical-align: top;
        }
        .info-label {
            color: #8a90ab;
            width: 130px;
        }
        .info-value {
            color: #262a41;
            font-weight: bold;
        }

        .summary-box {
            background: #f6f7fb;
            border: 1px solid #eceef4;
            border-radius: 6px;
            padding: 10px 12px;
            line-height: 1.5;
        }

        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }
        .details-table th {
            text-align: left;
            background: #f6f7fb;
            padding: 6px 8px;
            font-size: 9px;
            text-transform: uppercase;
            color: #666d8c;
            border-bottom: 1px solid #eceef4;
        }
        .details-table td {
            padding: 6px 8px;
            border-bottom: 1px solid #f2f3f7;
        }

        .signatures-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 24px;
        }
        .signatures-table td {
            width: 50%;
            vertical-align: top;
            padding-right: 20px;
        }
        .signature-line {
            margin-top: 28px;
            border-top: 1px solid #b6bccf;
            padding-top: 4px;
            font-size: 9px;
            color: #8a90ab;
        }
        .signature-name {
            font-size: 11px;
            font-weight: bold;
            color: #262a41;
        }

        .footer-table {
            width: 100%;
            margin-top: 28px;
            border-top: 1px solid #eceef4;
            padding-top: 8px;
        }
        .qr-box {
            width: 60px;
            height: 60px;
            border: 1.5px dashed #b6bccf;
            text-align: center;
            font-size: 7px;
            color: #8a90ab;
            padding: 4px;
        }
        .footer-note {
            font-size: 8px;
            color: #b6bccf;
        }
    </style>
</head>
<body>

    {{-- Header --}}
    <table class="header-table">
        <tr>
            <td>
                <div class="company-name">{{ $company->name() }}</div>
                @foreach ($company->lines() as $line)
                    <div class="company-sub">{{ $line }}</div>
                @endforeach
                <div class="company-sub">Rapporto tecnico di intervento</div>
            </td>
            <td style="text-align: right;">
                <div class="doc-title">Rapporto N.</div>
                <div class="doc-number">{{ $report->qr_payload ?? ('ZN-RPT-'.str_pad($report->id, 5, '0', STR_PAD_LEFT)) }}</div>
            </td>
        </tr>
    </table>

    {{-- Dati cliente e intervento --}}
    <div class="section-title">Dati intervento</div>
    <table class="info-table">
        <tr>
            <td class="info-label">Cliente</td>
            <td class="info-value">{{ $workOrder->site->customer->name }}</td>
            <td class="info-label">Data intervento</td>
            <td class="info-value">{{ $workOrder->scheduled_start->translatedFormat('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td class="info-label">Sede</td>
            <td class="info-value">
                {{ $workOrder->site->name }},
                {{ collect([$workOrder->site->address, $workOrder->site->city, $workOrder->site->province])->filter()->implode(', ') ?: '-' }}
            </td>
            <td class="info-label">Tecnico</td>
            <td class="info-value">{{ $workOrder->technicianDisplayName() ?? '-' }}</td>
        </tr>
        <tr>
            <td class="info-label">Ordine di lavoro</td>
            <td class="info-value">{{ $workOrder->code }}: {{ $workOrder->title }}</td>
            <td class="info-label">P.IVA / CF</td>
            <td class="info-value">{{ $workOrder->site->customer->vat_number ?? '-' }}</td>
        </tr>
    </table>

    {{-- Riepilogo --}}
    <div class="section-title">Riepilogo del lavoro svolto</div>
    <div class="summary-box">
        {{ $report->summary }}
    </div>

    @if ($workedSeconds > 0)
        <div class="section-title">Tempo lavorato</div>
        <div class="summary-box">{{ intdiv($workedSeconds, 3600) }}h {{ str_pad((string) intdiv($workedSeconds % 3600, 60), 2, '0', STR_PAD_LEFT) }}m</div>
    @endif

    @if ($materials->isNotEmpty())
        <div class="section-title">Materiali usati</div>
        <table class="details-table">
            <tbody>
                @foreach ($materials as $material)
                    <tr><td>{{ $material->name }}</td><td>{{ $material->quantity }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($notes->isNotEmpty())
        <div class="section-title">Note del tecnico</div>
        @foreach ($notes as $note)
            <div class="summary-box">{{ $note->body }}</div>
        @endforeach
    @endif

    {{-- Dettagli dinamici --}}
    @if (! empty($report->details))
        <div class="section-title">Dettagli tecnici</div>
        <table class="details-table">
            <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                <tr>
                    <th style="width: 40%;">Voce</th>
                    <th>Valore</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report->details as $row)
                    <tr>
                        <td>{{ $row['label'] ?? '-' }}</td>
                        <td>{{ $row['value'] ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Firme --}}
    <table class="signatures-table">
        <tr>
            <td>
                <div class="signature-line">
                    <div class="signature-name">{{ $report->technician_signature }}</div>
                    Firma tecnico
                </div>
            </td>
            <td>
                <div class="signature-line">
                    @if ($report->customer_signature_image)
                        <img src="{{ $report->customer_signature_image }}" alt="Firma del cliente" style="height: 55px;">
                    @endif
                    <div class="signature-name">{{ $report->customer_signature ?: '-' }}</div>
                    Firma cliente (per accettazione)
                </div>
            </td>
        </tr>
    </table>

    {{-- Footer con QR/codice verifica --}}
    <table class="footer-table">
        <tr>
            <td style="width: 60px;">
                <div class="qr-box">
                    QR<br />{{ $report->qr_payload }}
                </div>
            </td>
            <td style="vertical-align: middle; padding-left: 12px;">
                <div class="footer-note">
                    Documento generato il {{ now()->toDisplayTimezone()->translatedFormat('d/m/Y H:i') }}.<br />
                    Codice di verifica: {{ $report->qr_payload }}. Conservare per eventuali contestazioni.
                </div>
            </td>
        </tr>
    </table>

</body>
</html>
