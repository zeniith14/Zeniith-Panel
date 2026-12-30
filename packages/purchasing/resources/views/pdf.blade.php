<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <title>Ordine {{ $order->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; width: 50%; padding-bottom: 18px; }
        .goods th, .goods td { border: 1px solid #d1d5db; padding: 6px; text-align: left; }
        .goods .number { text-align: right; width: 80px; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td><strong>{{ $company->name() }}</strong><br>@foreach ($company->lines() as $line){{ $line }}<br>@endforeach</td>
            <td>Fornitore<br><strong>{{ $order->supplier->name }}</strong>@if ($order->supplier->vat_number)<br>P. IVA {{ $order->supplier->vat_number }}@endif</td>
        </tr>
    </table>
    <h2>Ordine {{ $order->number }} del {{ $order->ordered_on->format('d/m/Y') }}</h2>
    @if ($order->expected_on)<p>Consegna richiesta entro il {{ $order->expected_on->format('d/m/Y') }}.</p>@endif
    <table class="goods">
        <thead><tr><th>Descrizione</th><th class="number">Quantità</th><th class="number">Prezzo</th><th class="number">Importo</th></tr></thead>
        <tbody>
            @foreach ($order->lines as $line)
                <tr>
                    <td>{{ $line->description }}</td>
                    <td class="number">{{ rtrim(rtrim(number_format((float) $line->quantity, 4, ',', '.'), '0'), ',') }}</td>
                    <td class="number">{{ number_format((float) $line->unit_price, 2, ',', '.') }}</td>
                    <td class="number">{{ number_format((float) $line->quantity * (float) $line->unit_price, 2, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p style="text-align: right;"><strong>Totale senza IVA: {{ number_format((float) $order->total(), 2, ',', '.') }} €</strong></p>
    @if ($order->notes)<p>Note: {{ $order->notes }}</p>@endif
</body>
</html>
