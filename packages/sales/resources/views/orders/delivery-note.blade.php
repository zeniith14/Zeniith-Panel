<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <title>Documento di trasporto {{ $delivery->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; width: 50%; padding-bottom: 18px; }
        .goods th, .goods td { border: 1px solid #d1d5db; padding: 6px; text-align: left; }
        .goods .number { text-align: right; width: 90px; }
        .sign td { width: 50%; padding-top: 50px; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <strong>{{ $company->name() }}</strong><br>
                @foreach ($company->lines() as $line){{ $line }}<br>@endforeach
            </td>
            <td>
                Destinatario<br>
                <strong>{{ $order->customer->name }}</strong><br>
                @if ($order->customer->vat_number)P. IVA {{ $order->customer->vat_number }}<br>@endif
                @if ($site)
                    {{ $site->address }}<br>
                    {{ trim($site->postal_code.' '.$site->city.($site->province ? " ({$site->province})" : '')) }}
                @endif
            </td>
        </tr>
    </table>

    <h2>Documento di trasporto {{ $delivery->number }} del {{ $delivery->delivered_on->format('d/m/Y') }}</h2>
    <p>Riferimento: ordine {{ $order->number }}</p>

    <table class="goods">
        <thead><tr><th>Descrizione</th><th class="number">Quantità</th><th class="number">Unità</th></tr></thead>
        <tbody>
            @foreach ($delivery->lines as $line)
                <tr>
                    <td>{{ $line->documentLine->description }}</td>
                    <td class="number">{{ rtrim(rtrim(number_format((float) $line->quantity, 4, ',', '.'), '0'), ',') }}</td>
                    <td class="number">{{ $line->documentLine->unit }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($delivery->notes)<p>Note: {{ $delivery->notes }}</p>@endif

    <table class="sign">
        <tr><td>Firma di chi consegna ______________________</td><td>Firma di chi riceve ______________________</td></tr>
    </table>
</body>
</html>
