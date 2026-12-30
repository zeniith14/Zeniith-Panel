<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: sans-serif; font-size: 14px; color: #1f2937; line-height: 1.6; }
        .footer { margin-top: 24px; font-size: 12px; color: #6b7280; }
    </style>
</head>
<body>
    <p>Gentile {{ $document->customer?->name }},</p>
    <p>in allegato trova <strong>{{ $document->title }}</strong>.</p>
    @if ($note)
        <p>{{ $note }}</p>
    @endif
    @if ($actionUrl)
        <p><a href="{{ $actionUrl }}">Leggi il documento e rispondi (accetta o rifiuta)</a></p>
    @endif
    <p>Cordiali saluti,<br>{{ $company }}</p>
    <p class="footer">Documento generato automaticamente il {{ $version->generated_at->toDisplayTimezone()->format('d/m/Y H:i') }}.</p>
</body>
</html>
