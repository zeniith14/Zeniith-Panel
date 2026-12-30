@extends('layouts.app')

@section('title', $article->title)

@section('content')
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-1.5 text-xs text-ink-500">
                <a href="{{ route('knowledge.index') }}" class="text-brand-600 hover:underline">Knowledge</a>
                <span>/</span>
                <a href="{{ route('knowledge.index', ['space_id' => $article->space_id]) }}" class="hover:underline">{{ $article->space->name }}</a>
                @if ($article->parent)
                    <span>/</span>
                    <a href="{{ route('knowledge.articles.show', $article->parent) }}" class="hover:underline">{{ $article->parent->title }}</a>
                @endif
            </div>
            <h1 class="mt-1 text-2xl font-semibold text-ink-900">{{ $article->title }}</h1>
            <p class="mt-1 text-xs text-ink-500">
                Codice: <span class="font-mono">KB-{{ $article->id }}</span>
                · Stato: <strong>{{ \Modules\Knowledge\Models\KnowledgeArticle::STATUSES[$article->status] ?? $article->status }}</strong>
                · {{ $article->views_count }} letture
                @if ($article->space->isPublic() && $article->status === 'published')
                    · <a href="{{ route('knowledge.public.show', [$article->space->slug, $article->slug]) }}" target="_blank" class="text-brand-600 hover:underline">Apri pagina pubblica</a>
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('knowledge.edit')
                <a href="{{ route('knowledge.articles.edit', $article) }}" class="rounded-xl border border-ink-200 bg-white px-3.5 py-2 text-xs font-semibold text-ink-700 hover:bg-ink-50">Modifica</a>
                <a href="{{ route('knowledge.articles.create', ['space_id' => $article->space_id, 'parent_id' => $article->id]) }}" class="rounded-xl border border-ink-200 bg-white px-3.5 py-2 text-xs font-semibold text-ink-700 hover:bg-ink-50">+ Sotto-articolo</a>
            @endcan
            @can('knowledge.publish')
                <form method="POST" action="{{ route('knowledge.articles.publish', $article) }}">
                    @csrf
                    <input type="hidden" name="status" value="{{ $article->status === 'published' ? 'archived' : 'published' }}" />
                    <button type="submit" class="rounded-xl {{ $article->status === 'published' ? 'border border-ink-200 bg-white text-ink-700' : 'bg-success-600 text-white' }} px-3.5 py-2 text-xs font-semibold">
                        {{ $article->status === 'published' ? 'Archivia' : 'Pubblica' }}
                    </button>
                </form>
            @endcan
            @can('knowledge.manage')
                <form method="POST" action="{{ route('knowledge.articles.destroy', $article) }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="rounded-xl border border-critical-200 bg-white px-3 py-2 text-xs font-semibold text-critical-700">Elimina</button>
                </form>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <article class="space-y-5 lg:col-span-2">
            <div class="prose prose-sm max-w-none rounded-2xl border border-ink-100 bg-white p-6 text-ink-800">
                {!! $article->renderedHtml() !!}
            </div>

            @if ($article->children->isNotEmpty())
                <div class="rounded-2xl border border-ink-100 bg-white p-5">
                    <h2 class="mb-2 text-sm font-semibold text-ink-900">Sotto-articoli</h2>
                    <ul class="space-y-1.5 text-sm">
                        @foreach ($article->children as $child)
                            <li><a href="{{ route('knowledge.articles.show', $child) }}" class="text-brand-600 hover:underline">{{ $child->title }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-ink-100 bg-white px-5 py-4 text-xs">
                <span class="text-ink-600">Questo articolo ti è stato utile? ({{ $article->helpful_yes }} sì · {{ $article->helpful_no }} no)</span>
                <div class="flex gap-2">
                    <form method="POST" action="{{ route('knowledge.articles.feedback', $article) }}">@csrf<input type="hidden" name="helpful" value="1" /><button class="rounded-lg bg-success-50 px-3 py-1 font-semibold text-success-700">Sì, utile</button></form>
                    <form method="POST" action="{{ route('knowledge.articles.feedback', $article) }}">@csrf<input type="hidden" name="helpful" value="0" /><button class="rounded-lg bg-ink-100 px-3 py-1 font-medium text-ink-600">Da migliorare</button></form>
                </div>
            </div>
        </article>

        <aside class="space-y-5">
            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-xs">
                <h2 class="mb-2 text-sm font-semibold text-ink-900">Documenti collegati</h2>
                @forelse ($linkedDocuments as $doc)
                    <a href="{{ route('documents.show', $doc) }}" class="block border-t border-ink-100 py-1.5 font-medium text-brand-600 hover:underline">{{ $doc->title }}</a>
                @empty
                    <p class="text-ink-400">Collega un documento dall'archivio usando il codice <code>KB-{{ $article->id }}</code>.</p>
                @endforelse
            </div>

            <div class="rounded-2xl border border-ink-100 bg-white p-5 text-xs">
                <h2 class="mb-2 text-sm font-semibold text-ink-900">Cronologia revisioni</h2>
                <ul class="divide-y divide-ink-100">
                    @foreach ($article->revisions->take(10) as $rev)
                        <li class="flex items-start justify-between gap-2 py-2">
                            <div>
                                <span class="font-semibold text-ink-800">v{{ $rev->version_number }}</span>
                                <span class="text-ink-500">· {{ $rev->created_at->toDisplayTimezone()->format('d/m/Y H:i') }}</span>
                                <span class="block text-ink-500">{{ $rev->editor?->name ?? 'Sistema' }}{{ $rev->change_note ? " — {$rev->change_note}" : '' }}</span>
                            </div>
                            @can('knowledge.edit')
                                @if (! $loop->first)
                                    <form method="POST" action="{{ route('knowledge.articles.revisions.restore', [$article, $rev]) }}">
                                        @csrf
                                        <button type="submit" class="font-medium text-brand-600 hover:underline">Ripristina</button>
                                    </form>
                                @endif
                            @endcan
                        </li>
                    @endforeach
                </ul>
            </div>
        </aside>
    </div>
</div>
@endsection
