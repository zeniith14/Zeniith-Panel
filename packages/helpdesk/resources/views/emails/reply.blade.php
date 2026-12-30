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
    <p>{!! nl2br(e($reply->body)) !!}</p>
    <p>{{ $reply->user?->name }}<br>{{ config('app.name') }}</p>
    @if ($portalUrl)<p><a href="{{ $portalUrl }}">Segui la richiesta e rispondi</a></p>@endif
    <p class="footer">Richiesta {{ $ticket->number }}: {{ $ticket->title }}</p>
</body>
</html>
