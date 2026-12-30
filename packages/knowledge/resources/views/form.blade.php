@extends('layouts.app')

@section('title', $article ? "Modifica: {$article->title}" : 'Nuovo articolo Knowledge')

@section('content')
<div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-5 flex items-center justify-between">
        <h1 class="text-xl font-semibold text-ink-900">{{ $article ? 'Modifica articolo' : 'Nuovo articolo Knowledge' }}</h1>
        <a href="{{ $article ? route('knowledge.articles.show', $article) : route('knowledge.index') }}" class="text-sm font-medium text-ink-600 hover:underline">Annulla</a>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ $article ? route('knowledge.articles.update', $article) : route('knowledge.articles.store') }}" class="space-y-4 rounded-2xl border border-ink-100 bg-white p-6">
        @csrf
        @if ($article) @method('PUT') @endif

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-ink-700">Spazio *</label>
                <select name="space_id" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                    @foreach ($spaces as $sp)
                        <option value="{{ $sp->id }}" @selected(old('space_id', $defaultSpaceId) == $sp->id)>{{ $sp->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-ink-700">Articolo padre (gerarchia facoltativa)</label>
                <select name="parent_id" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                    <option value="">Nessuno (primo livello)</option>
                    @foreach ($parents as $p)
                        <option value="{{ $p->id }}" @selected(old('parent_id', $defaultParentId) == $p->id)>{{ $p->title }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label class="mb-1 block text-xs font-medium text-ink-700">Titolo *</label>
            <input type="text" name="title" required maxlength="200" value="{{ old('title', $article?->title) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
        </div>

        <div>
            <label class="mb-1 block text-xs font-medium text-ink-700">Riassunto breve</label>
            <input type="text" name="summary" maxlength="500" value="{{ old('summary', $article?->summary) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
        </div>

        <div>
            <label class="mb-1 block text-xs font-medium text-ink-700">Contenuto (supporta Markdown: # Titoli, **grassetto**, - elenchi, ```codice```) *</label>
            <textarea name="body" required rows="14" class="w-full rounded-xl border border-ink-200 px-3 py-2 font-mono text-sm">{{ old('body', $article?->body) }}</textarea>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-ink-700">Tag (separati da virgola)</label>
                <input type="text" name="tags" maxlength="500" value="{{ old('tags', $article?->tags) }}" placeholder="rete, onboarding, fatturazione" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
            </div>
            @if ($article)
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Nota di modifica (per la cronologia)</label>
                    <input type="text" name="change_note" maxlength="255" placeholder="es. Aggiornati i passaggi di configurazione" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-4">
            <label class="flex items-center gap-2 text-sm text-ink-700">
                <input type="checkbox" name="is_pinned" value="1" @checked(old('is_pinned', $article?->is_pinned)) class="rounded border-ink-300 text-brand-600" />
                Metti in evidenza nello spazio
            </label>
            @if (! $article)
                @can('knowledge.publish')
                    <label class="flex items-center gap-2 text-sm text-ink-700">
                        <input type="checkbox" name="publish_now" value="1" @checked(old('publish_now')) class="rounded border-ink-300 text-brand-600" />
                        Pubblica subito
                    </label>
                @endcan
            @endif
        </div>

        <div class="flex justify-end gap-3 border-t border-ink-100 pt-4">
            <button type="submit" class="rounded-xl bg-brand-600 px-5 py-2 text-sm font-semibold text-white hover:bg-brand-700">Salva articolo</button>
        </div>
    </form>
</div>
@endsection
