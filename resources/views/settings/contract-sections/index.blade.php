@extends('layouts.app')

@section('title', 'Sezioni di Contratto')

@section('content')
    <a href="{{ route('document-templates.index') }}" class="text-sm font-medium text-brand-600">← Torna ai template</a>
    <h2 class="mt-4 text-xl font-light text-ink-800">Sezioni di Contratto</h2>
    <p class="text-sm text-ink-500">Capitoli riusabili (es. "Condizioni generali", "SLA", "Privacy") componibili nei template documento.</p>
    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    <div class="mt-6 space-y-4">
        @foreach ($sections as $section)
            <form method="POST" action="{{ route('settings.contract-sections.update', $section) }}" class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
                @csrf @method('PUT')
                <div class="grid gap-3 md:grid-cols-3">
                    <input name="title" value="{{ $section->title }}" class="rounded-xl border border-ink-200 p-2.5">
                    <input name="slug" value="{{ $section->slug }}" class="rounded-xl border border-ink-200 p-2.5">
                    <input name="sort_order" type="number" value="{{ $section->sort_order }}" placeholder="Ordine" class="rounded-xl border border-ink-200 p-2.5">
                </div>
                <textarea name="body" rows="6" class="mt-3 w-full rounded-xl border border-ink-200 p-2.5 font-mono text-xs">{{ $section->body }}</textarea>
                <div class="mt-3 flex items-center justify-between">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($section->is_active)> Attiva</label>
                    <div class="flex gap-2">
                        <button class="rounded-lg bg-ink-800 px-3 py-2 text-sm text-white">Salva</button>
                    </div>
                </div>
            </form>
            <form method="POST" action="{{ route('settings.contract-sections.destroy', $section) }}" onsubmit="return confirm('Eliminare questa sezione?')">
                @csrf @method('DELETE')
                <button class="text-xs text-danger-600">Elimina "{{ $section->title }}"</button>
            </form>
        @endforeach

        <form method="POST" action="{{ route('settings.contract-sections.store') }}" class="rounded-2xl border border-dashed border-ink-200 bg-white p-5">
            @csrf
            <h3 class="font-semibold text-ink-900">Nuova sezione</h3>
            <div class="mt-3 grid gap-3 md:grid-cols-3">
                <input name="title" placeholder="Titolo (es. Condizioni generali)" class="rounded-xl border border-ink-200 p-2.5">
                <input name="slug" placeholder="slug" class="rounded-xl border border-ink-200 p-2.5">
                <input name="sort_order" type="number" placeholder="Ordine" class="rounded-xl border border-ink-200 p-2.5">
            </div>
            <textarea name="body" rows="6" placeholder="HTML del capitolo, con i placeholder disponibili" class="mt-3 w-full rounded-xl border border-ink-200 p-2.5 font-mono text-xs"></textarea>
            <button class="mt-3 rounded-lg bg-ink-800 px-3 py-2 text-sm text-white">Crea</button>
        </form>
    </div>
@endsection
