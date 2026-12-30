<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title>{{ $invoice->documentLabel() }} {{ $invoice->number ?? "Bozza #{$invoice->id}" }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1e293b; margin: 0; padding: 20px; }
        .watermark { position: fixed; top: 38%; left: 15%; font-size: 72px; color: rgba(203, 213, 225, 0.35); transform: rotate(-28deg); font-weight: bold; z-index: -1; }
        .row { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        .row td { vertical-align: top; }
        .company-name { font-size: 16px; font-weight: bold; color: #0f172a; margin-bottom: 4px; }
        .muted { color: #64748b; font-size: 9.5px; line-height: 1.45; }
        .doc-box { text-align: right; }
        .doc-title { font-size: 18px; font-weight: bold; color: #1d4ed8; text-transform: uppercase; }
        .doc-title.credit { color: #b91c1c; }
        .box { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 12px; margin-bottom: 16px; background: #f8fafc; }
        .box-label { font-size: 8.5px; text-transform: uppercase; letter-spacing: 0.06em; color: #64748b; margin-bottom: 3px; font-weight: bold; }
        table.lines { width: 100%; border-collapse: collapse; margin-top: 8px; margin-bottom: 16px; }
        table.lines th { background: #0f172a; color: #ffffff; text-align: left; padding: 7px 8px; font-size: 9px; text-transform: uppercase; }
        table.lines th.num, table.lines td.num { text-align: right; }
        table.lines td { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; }
        table.totals { width: 46%; margin-left: 54%; border-collapse: collapse; }
        table.totals td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; }
        table.totals tr.grand td { font-size: 12.5px; font-weight: bold; background: #f1f5f9; border-top: 2px solid #0f172a; border-bottom: 2px solid #0f172a; }
        .section-title { font-size: 10px; font-weight: bold; text-transform: uppercase; color: #334155; margin: 16px 0 6px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        .footer { margin-top: 26px; border-top: 1px solid #cbd5e1; padding-top: 8px; font-size: 8.5px; color: #64748b; text-align: center; }
    </style>
</head>
<body>
    @if ($invoice->status === 'draft')
        <div class="watermark">BOZZA</div>
    @elseif ($invoice->status === 'cancelled')
        <div class="watermark">ANNULLATA</div>
    @endif

    <table class="row">
        <tr>
            <td style="width: 55%;">
                <div class="company-name">{{ $settings->company_name ?: config('app.name') }}</div>
                <div class="muted">
                    @if ($settings->fullAddress()){{ $settings->fullAddress() }}<br>@endif
                    @if ($settings->vat_number)P.IVA: {{ $settings->vat_number }}@endif
                    @if ($settings->fiscal_code) · C.F.: {{ $settings->fiscal_code }}@endif
                    @if ($settings->vat_number || $settings->fiscal_code)<br>@endif
                    @if ($settings->email)Email: {{ $settings->email }}@endif
                    @if ($settings->pec) · PEC: {{ $settings->pec }}@endif
                    @if ($settings->phone)<br>Tel: {{ $settings->phone }}@endif
                </div>
            </td>
            <td style="width: 45%;" class="doc-box">
                <div class="doc-title {{ $invoice->isCreditNote() ? 'credit' : '' }}">{{ $invoice->documentLabel() }}</div>
                <div style="font-size: 13px; font-weight: bold; margin-top: 4px;">
                    {{ $invoice->number ?? "Bozza #{$invoice->id}" }}
                </div>
                <div class="muted" style="margin-top: 4px;">
                    Data: {{ $invoice->issued_at?->toDisplayTimezone()->format('d/m/Y') ?? 'Non emessa' }}<br>
                    @if ($invoice->due_date)Scadenza: {{ $invoice->due_date->format('d/m/Y') }}<br>@endif
                    @if ($invoice->creditForInvoice)Rif. fattura: {{ $invoice->creditForInvoice->number }}@endif
                </div>
            </td>
        </tr>
    </table>

    <div class="box">
        <div class="box-label">Spettabile</div>
        <div style="font-size: 12px; font-weight: bold;">{{ $snapshot['name'] ?? $invoice->customer->name }}</div>
        <div class="muted">
            @if (! empty($snapshot['address'])){{ $snapshot['address'] }}<br>@endif
            @if (! empty($snapshot['vat_number']))P.IVA: {{ $snapshot['vat_number'] }}@endif
            @if (! empty($snapshot['fiscal_code'])) · C.F.: {{ $snapshot['fiscal_code'] }}@endif
            @if (! empty($snapshot['sdi_code'])) · SDI: {{ $snapshot['sdi_code'] }}@endif
            @if (! empty($snapshot['pec'])) · PEC: {{ $snapshot['pec'] }}@endif
        </div>
    </div>

    <div style="margin-bottom: 10px;">
        <strong>Oggetto:</strong> {{ $invoice->description }}
    </div>

    @if ($invoice->lines->isNotEmpty())
        <table class="lines">
            <thead>
                <tr>
                    <th style="width: 42%;">Descrizione</th>
                    <th class="num" style="width: 10%;">Q.tà</th>
                    <th class="num" style="width: 14%;">Prezzo</th>
                    <th class="num" style="width: 9%;">Sc.%</th>
                    <th class="num" style="width: 10%;">IVA</th>
                    <th class="num" style="width: 15%;">Imponibile</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->lines as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td class="num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2, ',', '.'), '0'), ',') }} {{ $line->unit }}</td>
                        <td class="num">€ {{ number_format((float) $line->unit_price, 2, ',', '.') }}</td>
                        <td class="num">{{ (float) $line->discount_percent > 0 ? number_format((float) $line->discount_percent, 2, ',', '.').'%' : '-' }}</td>
                        <td class="num">{{ number_format((float) $line->tax_rate, 0) }}%{{ $line->tax_natura ? " {$line->tax_natura}" : '' }}</td>
                        <td class="num">€ {{ number_format((float) $line->net_total, 2, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals">
            @foreach ($invoice->taxSummaries as $summary)
                <tr>
                    <td>Imponibile IVA {{ number_format((float) $summary->tax_rate, 0) }}%{{ $summary->tax_natura ? " ({$summary->tax_natura})" : '' }}</td>
                    <td style="text-align: right;">€ {{ number_format((float) $summary->taxable_total, 2, ',', '.') }}</td>
                </tr>
                <tr>
                    <td>Imposta IVA {{ number_format((float) $summary->tax_rate, 0) }}%</td>
                    <td style="text-align: right;">€ {{ number_format((float) $summary->tax_total, 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="grand">
                <td>Totale {{ $invoice->isCreditNote() ? 'nota di credito' : 'fattura' }}</td>
                <td style="text-align: right;">€ {{ number_format((float) $invoice->amount, 2, ',', '.') }}</td>
            </tr>
            @if ((float) $invoice->paidTotal() != 0.0)
                <tr>
                    <td>Già {{ $invoice->isCreditNote() ? 'rimborsato' : 'incassato' }}</td>
                    <td style="text-align: right;">€ {{ number_format((float) $invoice->paidTotal(), 2, ',', '.') }}</td>
                </tr>
                <tr>
                    <td><strong>Saldo residuo</strong></td>
                    <td style="text-align: right;"><strong>€ {{ number_format((float) $invoice->balance(), 2, ',', '.') }}</strong></td>
                </tr>
            @endif
        </table>
    @else
        <div class="box">
            <strong>Totale documento:</strong> € {{ number_format((float) $invoice->amount, 2, ',', '.') }}
        </div>
    @endif

    @if (! $invoice->isCreditNote() && ($settings->iban || count($schedule) > 1))
        <div class="section-title">Pagamento e scadenze</div>
        <div class="muted">
            Modalità: {{ \Modules\Billing\Models\BillingSetting::PAYMENT_METHODS[$invoice->payment_method_code] ?? $invoice->payment_method_code }}<br>
            @if ($settings->iban)
                IBAN: <strong>{{ $settings->iban }}</strong>@if ($settings->bank_name) ({{ $settings->bank_name }})@endif<br>
            @endif
            @if (count($schedule) > 1)
                @foreach ($schedule as $row)
                    Rata {{ $row['position'] }}: {{ $row['due_date']?->format('d/m/Y') ?? '-' }} — € {{ number_format((float) $row['amount'], 2, ',', '.') }}@if ($row['note']) ({{ $row['note'] }})@endif<br>
                @endforeach
            @endif
        </div>
    @endif

    @if ($invoice->notes)
        <div class="section-title">Note</div>
        <div class="muted">{{ $invoice->notes }}</div>
    @endif

    <div class="footer">
        {{ $settings->footer_notes ?: 'Documento generato da Zeniith Panel — Copia di cortesia non valida ai fini fiscali se non accompagnata dall\'originale XML trasmesso tramite SDI.' }}
    </div>
</body>
</html>
