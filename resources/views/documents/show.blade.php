@extends('layouts.app')

@section('title', $document->title)

@section('content')
    @php $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="max-w-4xl space-y-4">
        <div>
            <a href="{{ route('documents.index') }}" class="text-sm font-medium text-brand-600">Documenti</a>
            <h1 class="text-xl font-light text-ink-800">@if ($document->number){{ $document->number }} · @endif{{ $document->title }}</h1>
            @if ($document->customer)<p class="text-sm text-ink-500"><a href="{{ route('clients.show', $document->customer) }}" class="text-brand-600">{{ $document->customer->name }}</a></p>@endif
        </div>
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif
        @if (session('share_url'))
            <div role="status" class="rounded-xl border border-ink-200 bg-warning-50 p-3 text-sm text-warning-700">
                Copia il link adesso: non sarà più mostrato.
                <code class="mt-1 block select-all break-all rounded-lg bg-white px-3 py-2 text-xs text-ink-800">{{ session('share_url') }}</code>
            </div>
        @endif

        @can('documents.organize')
            <form method="POST" action="{{ route('documents.update', $document) }}" class="grid gap-3 rounded-2xl border border-ink-200 bg-white p-5 md:grid-cols-3">
                @csrf @method('PUT')
                <label class="text-sm">Titolo<input name="title" required maxlength="255" value="{{ old('title', $document->title) }}" class="{{ $input }}"></label>
                <label class="text-sm">Cartella
                    <select name="document_folder_id" class="{{ $input }}">
                        <option value="">Nessuna</option>
                        @foreach ($folders as $id => $path)<option value="{{ $id }}" @selected($document->document_folder_id === $id)>{{ $path }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm">Tag, separati da virgola<input name="tags" maxlength="500" value="{{ old('tags', $document->tags->pluck('name')->implode(', ')) }}" class="{{ $input }}"></label>
                <div class="md:col-span-3"><button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva</button></div>
            </form>
        @endcan

        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <h2 class="font-semibold text-ink-900">Versioni</h2>
            <ul class="mt-2 divide-y divide-ink-100">
                @foreach ($document->versions as $version)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span>Versione {{ $version->version_number }} · {{ $version->status->label() }}
                            <span class="block text-xs text-ink-500">{{ $version->generated_at->toDisplayTimezone()->format('d/m/Y H:i') }} · {{ $version->generatedBy?->name }} · {{ number_format($version->size_bytes / 1024, 0, ',', '.') }} KB</span>
                        </span>
                        <div class="flex items-center gap-3">
                            @foreach (app(\App\Support\Documents\DocumentVersionActions::class)->views() as $actionView)
                                @include($actionView)
                            @endforeach
                            <a href="{{ route('documents.versions.download', [$document, $version]) }}" class="font-medium text-brand-600">Scarica</a>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($document->isUploaded())
                @can('documents.create')
                    <form method="POST" action="{{ route('documents.versions.store', $document) }}" enctype="multipart/form-data" class="mt-3 flex flex-wrap items-center gap-2">
                        @csrf
                        <label>Nuova versione <input type="file" name="file" required class="rounded-xl border border-ink-200 p-2"></label>
                        <button class="rounded-xl border border-ink-200 px-3 py-2 font-medium">Carica</button>
                    </form>
                @endcan
            @endif
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <h2 class="font-semibold text-ink-900">Collegato a</h2>
            <ul class="mt-2 divide-y divide-ink-100">
                @forelse ($links as $row)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span>{{ $row['label'] }}:
                            @if ($row['target'] && $row['target']['url'])<a href="{{ $row['target']['url'] }}" class="text-brand-600">{{ $row['target']['title'] }}</a>
                            @else {{ $row['target']['title'] ?? 'non disponibile' }} @endif
                        </span>
                        @can('documents.organize')
                            <form method="POST" action="{{ route('documents.links.destroy', [$document, $row['link']]) }}">@csrf @method('DELETE')<button class="text-xs text-danger-600">Togli</button></form>
                        @endcan
                    </li>
                @empty
                    <li class="py-2 text-ink-400">Nessun collegamento.</li>
                @endforelse
            </ul>
            @can('documents.organize')
                <form method="POST" action="{{ route('documents.links.store', $document) }}" class="mt-3 flex flex-wrap items-center gap-2">
                    @csrf
                    <select name="type" aria-label="Tipo di collegamento" class="rounded-xl border border-ink-200 px-3 py-2">
                        @foreach ($targets as $key => $target)<option value="{{ $key }}">{{ $target->label() }}</option>@endforeach
                    </select>
                    <input name="code" required maxlength="100" placeholder="Codice, es. CLI-00001" aria-label="Codice" class="rounded-xl border border-ink-200 px-3 py-2">
                    <button class="rounded-xl border border-ink-200 px-3 py-2 font-medium">Collega</button>
                </form>
            @endcan
        </section>

        @can('documents.share')
            <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
                <h2 class="font-semibold text-ink-900">Condivisione</h2>
                <p class="text-xs text-ink-500">Chi ha il link scarica l'ultima versione, senza accedere al pannello.</p>
                <ul class="mt-2 divide-y divide-ink-100">
                    @foreach ($document->shareLinks as $link)
                        <li class="flex flex-wrap justify-between gap-2 py-2">
                            <span>{{ $link->revoked_at ? 'Revocato' : ($link->isUsable() ? 'Valido fino al '.$link->expires_at->format('d/m/Y') : 'Scaduto') }}{{ $link->password ? ' · con password' : '' }} · scaricato {{ $link->downloads }} volte</span>
                            @if ($link->isUsable())
                                <form method="POST" action="{{ route('documents.shares.destroy', [$document, $link]) }}">@csrf @method('DELETE')<button class="text-xs text-danger-600">Revoca</button></form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('documents.shares.store', $document) }}" class="mt-3 flex flex-wrap items-center gap-2">
                    @csrf
                    <label>Giorni <input type="number" name="days" min="1" max="90" value="7" required class="w-20 rounded-xl border border-ink-200 px-3 py-2"></label>
                    <input type="password" name="password" minlength="8" maxlength="100" autocomplete="new-password" placeholder="Password facoltativa" aria-label="Password facoltativa" class="rounded-xl border border-ink-200 px-3 py-2">
                    <button class="rounded-xl border border-ink-200 px-3 py-2 font-medium">Crea link</button>
                </form>
            </section>
        @endcan
    </div>
@endsection
