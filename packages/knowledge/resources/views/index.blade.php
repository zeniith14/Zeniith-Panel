@extends('layouts.app')

@section('title', 'Knowledge Base')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Knowledge Base</h1>
            <p class="mt-0.5 text-sm text-ink-500">Procedure interne, guide operative, manuali e FAQ pubbliche (<a href="{{ route('knowledge.public.index') }}" target="_blank" class="text-brand-600 hover:underline">/kb</a>).</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('knowledge.manage')
                <button type="button" @click="$dispatch('open-modal', 'new-space')" class="rounded-xl border border-ink-200 bg-white px-3.5 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Nuovo spazio</button>
            @endcan
            @can('knowledge.edit')
                <a href="{{ route('knowledge.articles.create', array_filter(['space_id' => $filters['space_id']])) }}" class="inline-flex items-center gap-1.5 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                    <x-icon name="plus" class="h-4 w-4" />
                    Nuovo articolo
                </a>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
        <aside class="space-y-2 rounded-2xl border border-ink-100 bg-white p-4">
            <h2 class="px-2 text-xs font-semibold uppercase tracking-wide text-ink-400">Spazi</h2>
            <a href="{{ route('knowledge.index') }}" class="flex items-center justify-between rounded-xl px-3 py-2 text-sm {{ ! $filters['space_id'] ? 'bg-brand-50 font-semibold text-brand-700' : 'text-ink-700 hover:bg-ink-50' }}">
                <span>Tutti gli spazi</span>
            </a>
            @foreach ($spaces as $sp)
                <div class="flex items-center justify-between rounded-xl px-3 py-2 text-sm {{ (int) $filters['space_id'] === $sp->id ? 'bg-brand-50 font-semibold text-brand-700' : 'text-ink-700 hover:bg-ink-50' }}">
                    <a href="{{ route('knowledge.index', ['space_id' => $sp->id]) }}" class="min-w-0 flex-1 truncate">
                        {{ $sp->name }}
                        @if ($sp->isPublic())<span class="ml-1 rounded bg-success-50 px-1.5 py-0.5 text-[10px] font-semibold text-success-700">Pubblico</span>@endif
                    </a>
                    <span class="ml-2 text-xs text-ink-400">{{ $sp->articles_count }}</span>
                </div>
            @endforeach
        </aside>

        <div class="space-y-4 lg:col-span-3">
            <form method="GET" action="{{ route('knowledge.index') }}" class="flex flex-wrap gap-2">
                @if ($filters['space_id'])<input type="hidden" name="space_id" value="{{ $filters['space_id'] }}" />@endif
                <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cerca titolo, testo, tag…" class="min-w-52 flex-1 rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm" />
                <select name="status" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                    <option value="">Tutti gli stati</option>
                    @foreach ($statuses as $k => $l)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $l }}</option>@endforeach
                </select>
                <button type="submit" class="rounded-xl bg-ink-800 px-4 py-2 text-sm font-medium text-white">Cerca</button>
            </form>

            <div class="divide-y divide-ink-100 rounded-2xl border border-ink-100 bg-white">
                @forelse ($articles as $art)
                    <div class="p-4 transition hover:bg-ink-50/40">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($art->is_pinned)<span class="rounded bg-warning-50 px-1.5 py-0.5 text-[10px] font-semibold text-warning-800">In evidenza</span>@endif
                                    <a href="{{ route('knowledge.articles.show', $art) }}" class="text-base font-semibold text-ink-900 hover:text-brand-700 hover:underline">{{ $art->title }}</a>
                                </div>
                                @if ($art->summary)
                                    <p class="mt-1 text-xs text-ink-600">{{ $art->summary }}</p>
                                @endif
                                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-ink-400">
                                    <span>{{ $art->space->name }}</span>
                                    <span>·</span>
                                    <span>Aggiornato {{ $art->updated_at->toDisplayTimezone()->format('d/m/Y') }}</span>
                                    <span>·</span>
                                    <span>{{ $art->views_count }} letture</span>
                                    @foreach ($art->tagList() as $t)
                                        <a href="{{ route('knowledge.index', ['tag' => $t]) }}" class="rounded-full bg-ink-100 px-2 py-0.5 text-[11px] text-ink-600 hover:bg-ink-200">#{{ $t }}</a>
                                    @endforeach
                                </div>
                            </div>
                            <span class="zn-badge {{ $art->status === 'published' ? 'bg-success-50 text-success-700' : ($art->status === 'draft' ? 'bg-warning-50 text-warning-700' : 'bg-ink-100 text-ink-500') }}">
                                {{ $statuses[$art->status] ?? $art->status }}
                            </span>
                        </div>
                    </div>
                @empty
                    <p class="p-8 text-center text-sm text-ink-400">Nessun articolo trovato.</p>
                @endforelse
            </div>
            <div>{{ $articles->links() }}</div>
        </div>
    </div>
</div>

@can('knowledge.manage')
    <x-modal name="new-space" max-width="md">
        <form method="POST" action="{{ route('knowledge.spaces.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-4"><h3 class="text-base font-semibold text-ink-900">Nuovo spazio Knowledge</h3></div>
            <div class="space-y-3 px-6 py-5">
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Nome spazio *</label>
                    <input type="text" name="name" required maxlength="120" placeholder="es. Procedure interne, FAQ Clienti" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Visibilità *</label>
                    <select name="visibility" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        @foreach ($visibilities as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-ink-700">Descrizione</label>
                    <textarea name="description" rows="2" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-space')" class="rounded-xl px-4 py-2 text-sm text-ink-600">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Crea spazio</button>
            </div>
        </form>
    </x-modal>
@endcan
@endsection
