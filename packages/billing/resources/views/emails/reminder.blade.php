<!DOCTYPE html>
<html lang="it">
<head><meta charset="UTF-8"></head>
<body style="font-family: sans-serif; color: #1e293b; line-height: 1.5;">
    <p>Gentile {{ $invoice->customer->name }},</p>

    @if ($customMessage)
        <p>{{ $customMessage }}</p>
    @else
        <p>le segnaliamo che risulta ancora aperto il saldo relativo alla fattura <strong>{{ $invoice->number }}</strong>.</p>
    @endif

    <ul>
        <li><strong>Fattura:</strong> {{ $invoice->number }} ({{ $invoice->description }})</li>
        <li><strong>Scadenza:</strong> {{ $invoice->due_date?->format('d/m/Y') ?? '—' }}</li>
        <li><strong>Saldo residuo:</strong> € {{ number_format((float) $invoice->balance(), 2, ',', '.') }}</li>
        @if ($settings->iban)
            <li><strong>IBAN per il bonifico:</strong> {{ $settings->iban }}</li>
        @endif
    </ul>

    <p>Qualora avesse già provveduto al pagamento, la preghiamo di ignorare questa comunicazione.</p>

    <p>Cordiali saluti,<br>{{ $settings->company_name ?: config('app.name') }}</p>
</body>
</html>
