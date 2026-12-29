<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; line-height: 1.5; }
        h1 { font-size: 18px; } h2 { font-size: 14px; margin-top: 18px; }
        table { width: 100%; border-collapse: collapse; } td, th { border: 1px solid #d1d5db; padding: 4px; }
    </style>
</head>
<body>{!! $html !!}
@isset($totals)
    @unless ($totals->isEmpty())
        @include('pdf.partials.lines')
    @endunless
@endisset
</body>
</html>
