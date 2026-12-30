<!DOCTYPE html>
<html lang="it">
<head><meta charset="UTF-8"></head>
<body style="font-family: sans-serif; color: #1e293b; line-height: 1.5;">
    <p>Gentile {{ $invoice->customer->name }},</p>

    @if ($customMessage)
        <p>{{ $customMessage }}</p>
    @else
        <p>in allegato trova {{ $invoice->isCreditNote() ? 'la nota di credito' : 'la fattura' }} <strong>{{ $invoice->number }}</strong> relativa a: {{ $invoice->description }}.</p>
    @endif

    <ul>
        <li><strong>Documento:</strong> {{ $invoice->documentLabel() }} {{ $invoice->number }}</li>
        <li><strong>Data emissione:</strong> {{ $invoice->issued_at?->toDisplayTimezone()->format('d/m/Y') }}</li>
        <li><strong>Importo:</strong> € {{ number_format((float) $invoice->amount, 2, ',', '.') }}</li>
        @if ($invoice->due_date)
            <li><strong>Scadenza:</strong> {{ $invoice->due_date->format('d/m/Y') }}</li>
        @endif
        @if (! $invoice->isCreditNote() && $settings->iban)
            <li><strong>IBAN:</strong> {{ $settings->iban }}</li>
        @endif
    </ul>

    <p>Cordiali saluti,<br>{{ $settings->company_name ?: config('app.name') }}</p>
</body>
</html>
