<!DOCTYPE html>
<html lang="it">
<head><meta charset="utf-8"></head>
<body style="font-family: sans-serif; font-size: 14px; color: #1f2937; line-height: 1.6;">
    <p>{{ $text }}</p>
    <p><a href="{{ $url }}">{{ $button }}</a></p>
    <p>{{ config('app.name') }}</p>
    <p style="font-size: 12px; color: #6b7280;">Il link è personale: non inoltrarlo. Se non ti aspettavi questa email puoi ignorarla.</p>
</body>
</html>
