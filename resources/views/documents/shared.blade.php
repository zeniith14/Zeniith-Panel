<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>File condiviso</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-ink-100 p-4">
    <main class="mx-auto mt-12 max-w-md space-y-4 rounded-2xl border border-ink-200 bg-white p-6 text-sm">
        <h1 class="text-lg font-semibold text-ink-900">{{ $link->document->title }}</h1>
        <p class="text-ink-500">{{ strtoupper($version->extension()) }} · {{ number_format($version->size_bytes / 1024, 0, ',', '.') }} KB · disponibile fino al {{ $link->expires_at->format('d/m/Y') }}</p>
        @error('password')<p role="alert" class="text-danger-600">{{ $message }}</p>@enderror
        <form method="POST" action="{{ route('documents.share.download', $token) }}" class="space-y-3">
            @csrf
            @if ($link->password)
                <label class="block">Password<input type="password" name="password" required autocomplete="off" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2"></label>
            @endif
            <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Scarica</button>
        </form>
    </main>
</body>
</html>
