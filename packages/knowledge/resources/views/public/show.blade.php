<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $article->title }} — {{ $space->name }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-ink-50 py-10 px-4 text-ink-800">
<div class="mx-auto max-w-3xl space-y-5">
    <a href="{{ route('knowledge.public.index') }}" class="text-xs font-medium text-brand-600 hover:underline">← Tutte le guide</a>
    <article class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wide text-brand-600">{{ $space->name }}</p>
        <h1 class="mt-1 text-2xl font-semibold text-ink-900">{{ $article->title }}</h1>
        <div class="prose prose-sm mt-5 max-w-none text-ink-800">{!! $article->renderedHtml() !!}</div>
    </article>

    @if (session('status'))
        <div class="rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    <div class="flex items-center justify-between rounded-2xl border border-ink-200 bg-white px-5 py-4 text-xs">
        <span class="text-ink-600">Questa guida ti è stata utile?</span>
        <div class="flex gap-2">
            <form method="POST" action="{{ route('knowledge.public.feedback', [$space->slug, $article->slug]) }}">@csrf<input type="hidden" name="helpful" value="1" /><button class="rounded-lg bg-success-50 px-3 py-1 font-semibold text-success-700">Sì</button></form>
            <form method="POST" action="{{ route('knowledge.public.feedback', [$space->slug, $article->slug]) }}">@csrf<input type="hidden" name="helpful" value="0" /><button class="rounded-lg bg-ink-100 px-3 py-1 font-medium text-ink-600">No</button></form>
        </div>
    </div>
</div>
</body>
</html>
