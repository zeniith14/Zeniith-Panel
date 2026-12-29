@php
    $money = fn (string|float $value): string => number_format((float) $value, 2, ',', '.');
    $number = fn (string|float $value): string => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
@endphp
<table style="margin-top: 18px;">
    <thead>
        <tr><th align="left">Descrizione</th><th align="right">Q.tà</th><th align="right">Prezzo</th><th align="right">Sconto</th><th align="right">IVA</th><th align="right">Importo</th></tr>
    </thead>
    <tbody>
        @foreach ($totals->lines as $line)
            <tr>
                <td>@if ($line['sku'])<small>{{ $line['sku'] }}</small><br>@endif{{ $line['description'] }}</td>
                <td align="right">{{ $number($line['quantity']) }} {{ $line['unit'] }}</td>
                <td align="right">€ {{ number_format((float) $line['unit_price'], max(2, strlen(rtrim(substr(strrchr(number_format((float) $line['unit_price'], 8, '.', ''), '.'), 1), '0'))), ',', '.') }}</td>
                <td align="right">{{ (float) $line['discount_percent'] > 0 ? $number($line['discount_percent']).'%' : '-' }}</td>
                <td align="right">{{ $line['tax_natura'] ?: $number($line['tax_rate']).'%' }}</td>
                <td align="right">€ {{ $money($line['net_total']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<table style="margin-top: 8px; width: 55%; margin-left: 45%;">
    <tr><td>Imponibile</td><td align="right">€ {{ $money($totals->net) }}</td></tr>
    @foreach ($totals->summaries as $summary)
        <tr><td>IVA {{ $summary['tax_natura'] ?: $number($summary['tax_rate']).'%' }} su € {{ $money($summary['taxable_total']) }}</td><td align="right">€ {{ $money($summary['tax_total']) }}</td></tr>
    @endforeach
    <tr><td><strong>Totale</strong></td><td align="right"><strong>€ {{ $money($totals->gross) }}</strong></td></tr>
</table>
<p style="margin-top: 4px; font-size: 9px;">I prezzi delle righe sono IVA esclusa.</p>
