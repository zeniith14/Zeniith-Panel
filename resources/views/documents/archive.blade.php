@extends('layouts.app')

@section('title', 'Documenti')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-light text-ink-800">Documenti</h2>
            <p class="text-sm text-ink-500">Archivio di tutti i documenti generati: contratti, preventivi, ordini, schemi, rapporti di intervento.</p>
        </div>
        <div class="flex gap-2">
            @if ($unassignedCount > 0)
                <a href="{{ route('documents.unassigned') }}" class="rounded-xl border border-warning-200 bg-warning-50 px-3.5 py-2 text-sm font-medium text-warning-700">{{ $unassignedCount }} non associati</a>
            @endif
            @can('documents.organize')<a href="{{ route('document-folders.index') }}" class="rounded-xl border border-ink-200 px-3.5 py-2 text-sm font-medium text-ink-700">Cartelle</a>@endcan
            @can('documents.create')<a href="{{ route('documents.upload.create') }}" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Carica documento</a>@endcan
        </div>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-ink-400">Totale</p>
            <p class="mt-1 text-xl font-semibold text-ink-800">{{ $kpis->sum() }}</p>
        </div>
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-ink-400">Contratti</p>
            <p class="mt-1 text-xl font-semibold text-ink-800">{{ $kpis['contract'] ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-ink-400">Preventivi</p>
            <p class="mt-1 text-xl font-semibold text-ink-800">{{ $kpis['quote'] ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-ink-200 bg-white p-4 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-ink-400">Rapporti intervento</p>
            <p class="mt-1 text-xl font-semibold text-ink-800">{{ $kpis['intervention_report'] ?? 0 }}</p>
        </div>
    </div>

    <form method="GET" action="{{ route('documents.index') }}" class="mt-6 flex flex-wrap gap-3 rounded-2xl border border-ink-200 bg-white p-4 shadow-sm">
        <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cerca per cliente o titolo" class="min-w-[220px] flex-1 rounded-xl border border-ink-200 p-2.5 text-sm">
        <select name="type" class="rounded-xl border border-ink-200 p-2.5 text-sm">
            <option value="">Tutti i tipi</option>
            @foreach ($typeLabels as $value => $label)
                <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @if ($filterCustomer)
            <input type="hidden" name="customer_id" value="{{ $filterCustomer->id }}">
            <span class="inline-flex items-center rounded-xl bg-brand-50 px-3 text-sm font-medium text-brand-700">Cliente: {{ $filterCustomer->name }}</span>
        @endif
        <select name="folder_id" aria-label="Cartella" class="rounded-xl border border-ink-200 p-2.5 text-sm">
            <option value="">Tutte le cartelle</option>
            @foreach ($folders as $id => $path)<option value="{{ $id }}" @selected((int) ($filters['folder_id'] ?? 0) === $id)>{{ $path }}</option>@endforeach
        </select>
        @if ($tags->isNotEmpty())
            <select name="tag" aria-label="Tag" class="rounded-xl border border-ink-200 p-2.5 text-sm">
                <option value="">Tutti i tag</option>
                @foreach ($tags as $tag)<option value="{{ $tag }}" @selected(($filters['tag'] ?? '') === $tag)>{{ $tag }}</option>@endforeach
            </select>
        @endif
        <button class="rounded-xl bg-ink-800 px-4 py-2.5 text-sm font-medium text-white">Filtra</button>
        @if (($filters['q'] ?? '') !== '' || ($filters['type'] ?? '') !== '' || $filterCustomer)
            <a href="{{ route('documents.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-ink-500 hover:bg-ink-50">Azzera</a>
        @endif
    </form>

    <div class="mt-6 overflow-hidden border border-ink-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-ink-200 text-ink-600">
                <tr><th class="px-4 py-3">Titolo</th><th class="px-4 py-3">Cliente</th><th class="px-4 py-3">Tipo</th><th class="px-4 py-3">Data</th><th class="px-4 py-3">Stato</th><th class="px-4 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($documents as $document)
                    <tr>
                        <td class="px-4 py-3 font-medium text-ink-900">@if ($document->number)<span class="mr-1.5 font-mono text-xs text-ink-500">{{ $document->number }}</span>@endif<a href="{{ route('documents.show', $document) }}" class="hover:underline">{{ $document->title }}</a>@foreach ($document->tags as $tag) <span class="zn-badge bg-ink-100 text-ink-500">{{ $tag->name }}</span>@endforeach</td>
                        <td class="px-4 py-3">
                            @if ($document->customer)
                                <a href="{{ route('clients.show', $document->customer) }}" class="text-brand-600 hover:underline">{{ $document->customer->name }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3"><span class="zn-badge bg-ink-100 text-ink-600">{{ $typeLabels[$document->type] ?? $document->type }}</span></td>
                        <td class="px-4 py-3 text-ink-500">{{ $document->created_at->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-ink-500">{{ $document->latestVersion?->status?->label() ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($document->latestVersion)
                                <a href="{{ route('documents.versions.download', [$document, $document->latestVersion]) }}" class="text-brand-600">Scarica</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-ink-400">Nessun documento trovato.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $documents->links() }}</div>
@endsection
