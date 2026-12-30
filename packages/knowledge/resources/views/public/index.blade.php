<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centro assistenza — Knowledge Base</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-ink-50 py-10 px-4 text-ink-800">
<div class="mx-auto max-w-4xl space-y-6">
    <header class="rounded-2xl border border-ink-200 bg-white p-6 text-center shadow-sm">
        <h1 class="text-2xl font-semibold text-ink-900">Centro assistenza e guide</h1>
        <form method="GET" action="{{ route('knowledge.public.index') }}" class="mx-auto mt-4 flex max-w-lg gap-2">
            <input type="search" name="q" value="{{ $search }}" placeholder="Cerca nelle guide pubbliche…" class="flex-1 rounded-xl border border-ink-200 px-3.5 py-2 text-sm" />
            <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Cerca</button>
        </form>
    </header>

    @if ($search !== '')
        <section class="rounded-2xl border border-ink-200 bg-white p-5">
            <h2 class="mb-3 text-sm font-semibold text-ink-900">Risultati per "{{ $search }}"</h2>
            @forelse ($results as $art)
                <a href="{{ route('knowledge.public.show', [$art->space->slug, $art->slug]) }}" class="block border-t border-ink-100 py-2.5 hover:text-brand-700">
                    <span class="font-medium">{{ $art->title }}</span>
                    @if ($art->summary)<span class="block text-xs text-ink-500">{{ $art->summary }}</span>@endif
                </a>
            @empty
                <p class="text-sm text-ink-400">Nessun articolo trovato.</p>
            @endforelse
        </section>
    @else
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            @forelse ($spaces as $sp)
                <section class="rounded-2xl border border-ink-200 bg-white p-5">
                    <h2 class="text-base font-semibold text-ink-900">{{ $sp->name }}</h2>
                    @if ($sp->description)<p class="mt-1 text-xs text-ink-500">{{ $sp->description }}</p>@endif
                    <ul class="mt-3 space-y-1.5 text-sm">
                        @forelse ($sp->articles as $art)
                            <li><a href="{{ route('knowledge.public.show', [$sp->slug, $art->slug]) }}" class="text-brand-600 hover:underline">{{ $art->title }}</a></li>
                        @empty
                            <li class="text-xs text-ink-400">Nessun articolo pubblicato.</li>
                        @endforelse
                    </ul>
                </section>
            @empty
                <p class="col-span-2 text-center text-sm text-ink-400">Nessuna guida pubblica disponibile al momento.</p>
            @endforelse
        </div>
    @endif
</div>
</body>
</html>
