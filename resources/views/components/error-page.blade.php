@props(['code', 'title', 'message'])

{{-- Niente layout: deve aprirsi anche senza utente, database o asset compilati. --}}
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f6f8; color: #1f2937; font: 16px/1.5 system-ui, sans-serif; }
        main { max-width: 26rem; margin: 1rem; padding: 2rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 1rem; text-align: center; }
        p { color: #475569; }
        .code { margin: 0; font-size: .875rem; font-weight: 600; }
        h1 { margin: .25rem 0; font-size: 1.25rem; }
        a { display: inline-block; margin: .5rem .25rem 0; padding: .6rem 1rem; border: 1px solid #cbd5e1; border-radius: .75rem; color: #0f172a; font-weight: 600; text-decoration: none; }
        a.primary { background: #0c639c; border-color: #0c639c; color: #fff; }
        a:focus-visible { outline: 3px solid #38bdf8; outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <p class="code">Errore {{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $message }}</p>
        <a href="{{ url()->previous(url('/')) }}">Torna indietro</a>
        <a class="primary" href="{{ url('/') }}">Vai alla pagina iniziale</a>
    </main>
</body>
</html>
