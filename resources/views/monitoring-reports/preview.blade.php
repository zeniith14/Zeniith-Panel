<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anteprima report {{ $customer->name }} {{ $report->period_start->format('m/Y') }}</title>
    <style>
        body {
            margin: 0;
            background: #eef2f7;
        }

        .preview-shell {
            min-height: 100vh;
            padding: 0;
        }

        .preview-close {
            position: fixed;
            top: 18px;
            right: 24px;
            z-index: 10;
            color: #31527b;
            font-family: Arial, sans-serif;
            font-size: 28px;
            font-weight: 400;
            line-height: 1;
            text-decoration: none;
        }

        .preview-close:hover {
            color: #00509d;
        }

        /* Il pulsante "chiudi anteprima" e' un elemento della pagina del
           gestionale, non del documento - non deve mai comparire quando
           si stampa/esporta in PDF (bug reale, 18/09/2026: restava
           visibile come un riquadro fluttuante sopra il contenuto). */
        @media print {
            .preview-close {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <main class="preview-shell">
        <a class="preview-close" href="{{ route('monitoring-reports.show', [$customer, $report]) }}" aria-label="Chiudi anteprima">&times;</a>
        {!! $report->html !!}
    </main>
</body>
</html>
