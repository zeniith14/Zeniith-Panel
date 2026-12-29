@extends('layouts.app')

@section('title', 'Cartelle · '.$customer->name)

@php
    $backUrl = route('clients.show', $customer);

    if (! $folder->is_root) {
        $backUrl = $folder->parent?->is_root
            ? route('customer-folders.index', $customer)
            : route('customer-folders.show', [$customer, $folder->parent]);
    }
@endphp

@section('content')
    <div class="mx-auto flex min-h-[calc(100vh-9rem)] max-w-[1600px] flex-col">
        @if ($errors->any())
            <div class="mb-3 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
        @endif

        <section
            x-data="{ folderOpen: false, uploadOpen: false }"
            class="flex min-h-[38rem] flex-1 flex-col overflow-hidden border border-ink-200 bg-white"
        >
            {{-- Barra principale: mantiene il menu globale del gestionale e
                 riprende la struttura pulita del file manager di riferimento. --}}
            <header class="flex min-h-16 flex-wrap items-center justify-between gap-3 border-b border-ink-100 px-4 py-3 sm:px-5">
                <div class="flex min-w-0 items-center gap-2">
                    <a
                        href="{{ $backUrl }}"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-ink-500 transition hover:bg-ink-100 hover:text-ink-800"
                        aria-label="Torna indietro"
                    >
                        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m14.5 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-ink-300" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m9.5 6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                    <div class="min-w-0 sm:ml-1">
                        <div class="flex min-w-0 items-center gap-2">
                            <a href="{{ route('clients.show', $customer) }}" class="truncate text-sm font-semibold text-ink-800 hover:text-brand-600">{{ $customer->name }}</a>
                            @if (! $folder->is_root)
                                <span class="text-ink-300">/</span>
                                <span class="truncate text-sm font-medium text-ink-600">{{ $folder->name }}</span>
                            @endif
                            <span class="shrink-0 rounded-md bg-ink-100 px-1.5 py-0.5 text-[10px] font-semibold text-ink-500">{{ $items->count() }} {{ $items->count() === 1 ? 'elemento' : 'elementi' }}</span>
                        </div>
                        <p class="mt-0.5 hidden truncate text-[11px] text-ink-400 sm:block">Archivio privato del cliente</p>
                    </div>
                </div>

                <div class="flex items-center gap-1.5">
                    @can('managePermissions', $root)
                        <a href="{{ route('customer-folders.permissions', [$customer, $root]) }}" class="flex h-9 w-9 items-center justify-center rounded-lg text-ink-500 transition hover:bg-ink-100 hover:text-ink-800" title="Gestisci accessi" aria-label="Gestisci accessi">
                            <svg viewBox="0 0 24 24" fill="none" class="h-4.5 w-4.5"><path d="M16 20v-1.5c0-2-1.8-3.5-4-3.5s-4 1.5-4 3.5V20m4-8a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm6-1v6m-3-3h6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        </a>
                        <a href="{{ route('customer-folders.trash', $customer) }}" class="flex h-9 w-9 items-center justify-center rounded-lg text-ink-500 transition hover:bg-ink-100 hover:text-critical-700" title="Cestino" aria-label="Cestino">
                            <svg viewBox="0 0 24 24" fill="none" class="h-4.5 w-4.5"><path d="M4 7h16M9 7V4h6v3m3 0-1 14H7L6 7m4 4v6m4-6v6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </a>
                        <span class="mx-1 h-6 w-px bg-ink-100"></span>
                    @endcan

                    @can('createWithin', $folder)
                        <button type="button" @click="folderOpen = !folderOpen; uploadOpen = false" class="flex h-9 w-9 items-center justify-center rounded-lg text-ink-500 transition hover:bg-ink-100 hover:text-ink-800" title="Nuova cartella" aria-label="Nuova cartella">
                            <svg viewBox="0 0 24 24" fill="none" class="h-4.5 w-4.5"><path d="M3 7h7l2 2h9v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Zm13 6v5m-2.5-2.5h5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <button type="button" @click="uploadOpen = !uploadOpen; folderOpen = false" class="inline-flex items-center gap-2 rounded-lg bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">
                            <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 14v5h14v-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            Importa
                        </button>
                    @endcan
                </div>
            </header>

            @can('createWithin', $folder)
                <div x-show="folderOpen || uploadOpen" x-cloak x-transition class="border-b border-ink-100 bg-ink-50/60 px-4 py-3 sm:px-5">
                    <form x-show="folderOpen" method="POST" action="{{ route('customer-folders.folder.store', $customer) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="hidden" name="parent_id" value="{{ $folder->id }}">
                        <label for="folder-name" class="text-xs font-semibold text-ink-600">Nuova cartella</label>
                        <input id="folder-name" name="name" required maxlength="255" placeholder="Inserisci il nome" class="min-w-64 rounded-lg border-ink-200 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
                        <button class="rounded-lg bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white">Crea</button>
                        <button type="button" @click="folderOpen = false" class="rounded-lg px-3 py-2 text-sm font-medium text-ink-500 hover:bg-ink-100">Annulla</button>
                    </form>

                    <form x-show="uploadOpen" method="POST" enctype="multipart/form-data" action="{{ route('customer-folders.file.store', $customer) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="hidden" name="parent_id" value="{{ $folder->id }}">
                        <label for="file-upload" class="text-xs font-semibold text-ink-600">Importa file</label>
                        <input id="file-upload" type="file" name="file" required class="max-w-72 rounded-lg border border-ink-200 bg-white p-1.5 text-sm">
                        <input name="name" maxlength="255" placeholder="Nome personalizzato (facoltativo)" class="min-w-64 rounded-lg border-ink-200 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
                        <button class="rounded-lg bg-brand-600 px-3.5 py-2 text-sm font-semibold text-white">Carica</button>
                        <button type="button" @click="uploadOpen = false" class="rounded-lg px-3 py-2 text-sm font-medium text-ink-500 hover:bg-ink-100">Annulla</button>
                    </form>
                </div>
            @endcan

            {{-- Area file: niente riquadri permanenti, icone e nomi come nel
                 riferimento; il riquadro compare solo al passaggio del mouse. --}}
            <div class="grid flex-1 content-start grid-cols-[repeat(auto-fill,minmax(7.5rem,1fr))] gap-x-3 gap-y-6 overflow-y-auto p-5 sm:p-7">
                @forelse ($items as $item)
                    <article class="group relative min-w-0 rounded-xl px-2 py-3 text-center transition hover:bg-ink-50">
                        @if ($item->isFolder())
                            <a href="{{ route('customer-folders.show', [$customer, $item]) }}" class="flex min-h-28 flex-col items-center">
                                @include('customer-folders.partials.icon', ['type' => 'folder'])
                                <span class="mt-2 line-clamp-2 w-full break-words text-[12px] font-medium leading-4 text-ink-800">{{ $item->name }}</span>
                            </a>
                        @else
                            <a href="{{ route('customer-folders.download', [$customer, $item]) }}" class="flex min-h-28 flex-col items-center">
                                @include('customer-folders.partials.icon', ['type' => 'file', 'extension' => $item->original_extension])
                                <span class="mt-2 line-clamp-2 w-full break-words text-[12px] font-medium leading-4 text-ink-800">{{ $item->name }}</span>
                            </a>
                        @endif

                        <p class="mt-0.5 text-[10px] leading-3 text-ink-300">{{ $item->updated_at->toDisplayTimezone()->format('d/m/y H:i') }}</p>

                        @canany(['update', 'delete', 'managePermissions'], $item)
                            <details class="absolute right-1 top-1 text-left opacity-0 transition group-hover:opacity-100 open:opacity-100">
                                <summary class="flex h-7 w-7 cursor-pointer list-none items-center justify-center rounded-lg bg-white text-ink-500 shadow-sm ring-1 ring-ink-100">⋮</summary>
                                <div class="absolute right-0 z-20 mt-1 w-52 space-y-1 rounded-xl border border-ink-200 bg-white p-2 shadow-xl">
                                    @can('update', $item)
                                        <form method="POST" action="{{ route('customer-folders.rename', [$customer, $item]) }}" class="space-y-1.5">
                                            @csrf @method('PATCH')
                                            <input name="name" value="{{ $item->name }}" required maxlength="255" class="w-full rounded-lg border-ink-200 px-2 py-1.5 text-xs">
                                            <button class="w-full rounded-lg bg-ink-100 px-2 py-1.5 text-xs font-semibold text-ink-700">Rinomina</button>
                                        </form>
                                    @endcan
                                    @can('managePermissions', $item)
                                        <a href="{{ route('customer-folders.permissions', [$customer, $item]) }}" class="block rounded-lg px-2 py-1.5 text-xs font-semibold text-ink-700 hover:bg-ink-50">Gestisci accessi</a>
                                    @endcan
                                    @can('delete', $item)
                                        <form method="POST" action="{{ route('customer-folders.destroy', [$customer, $item]) }}" onsubmit="return confirm('Spostare questo elemento e il suo contenuto nel cestino?')">
                                            @csrf @method('DELETE')
                                            <button class="w-full rounded-lg px-2 py-1.5 text-left text-xs font-semibold text-critical-700 hover:bg-critical-50">Sposta nel cestino</button>
                                        </form>
                                    @endcan
                                </div>
                            </details>
                        @endcanany
                    </article>
                @empty
                    <div class="col-span-full flex min-h-72 flex-col items-center justify-center text-center">
                        <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-ink-50 text-ink-300">
                            <x-icon name="folder" class="h-8 w-8" />
                        </span>
                        <p class="mt-4 text-sm font-medium text-ink-500">Questa cartella è vuota</p>
                        <p class="mt-1 text-xs text-ink-400">Crea una cartella o importa il primo documento.</p>
                    </div>
                @endforelse
            </div>

            <footer class="flex min-h-11 flex-wrap items-center justify-between gap-2 border-t border-ink-100 bg-ink-50/40 px-5 py-2 text-[11px] text-ink-400">
                <nav class="flex min-w-0 items-center gap-1.5">
                    <a href="{{ route('clients.show', $customer) }}" class="hover:text-brand-600">{{ $customer->name }}</a>
                    <span>/</span>
                    <a href="{{ route('customer-folders.index', $customer) }}" class="hover:text-brand-600">Cartelle</a>
                    @foreach ($breadcrumb as $node)
                        <span>/</span>
                        <a href="{{ route('customer-folders.show', [$customer, $node]) }}" class="max-w-40 truncate font-medium text-ink-600 hover:text-brand-600">{{ $node->name }}</a>
                    @endforeach
                </nav>
                <span>{{ $items->where('type', 'folder')->count() }} cartelle · {{ $items->where('type', 'file')->count() }} file</span>
            </footer>
        </section>
    </div>
@endsection
