@extends('layouts.app')

@section('title', 'Template documenti')

@section('content')
    <h2 class="text-xl font-light text-ink-800">Template documenti</h2>
    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @foreach ($templates as $template)
                <form method="POST" action="{{ route('document-templates.update', $template) }}" class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
                    @csrf @method('PUT')
                    <div class="grid gap-3 md:grid-cols-3">
                        <input name="name" value="{{ $template->name }}" class="rounded-xl border border-ink-200 p-2.5">
                        <input name="slug" value="{{ $template->slug }}" class="rounded-xl border border-ink-200 p-2.5">
                        <input name="contract_type" value="{{ $template->contract_type }}" class="rounded-xl border border-ink-200 p-2.5">
                    </div>
                    <textarea name="body" rows="8" class="mt-3 w-full rounded-xl border border-ink-200 p-2.5 font-mono text-xs">{{ $template->body }}</textarea>
                    <input name="sections" value="{{ $template->sections->pluck('slug')->implode(',') }}" placeholder="Sezioni (slug separati da virgola, nell'ordine desiderato)" class="mt-3 w-full rounded-xl border border-ink-200 p-2.5 text-sm">
                    <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($template->is_active)> Attivo</label>
                    <button class="mt-3 rounded-lg bg-ink-800 px-3 py-2 text-sm text-white">Salva</button>
                </form>
            @endforeach
            <form method="POST" action="{{ route('document-templates.store') }}" class="rounded-2xl border border-dashed border-ink-200 bg-white p-5">
                @csrf
                <h3 class="font-semibold text-ink-900">Nuovo template</h3>
                <div class="mt-3 grid gap-3 md:grid-cols-3">
                    <input name="name" placeholder="Nome" class="rounded-xl border border-ink-200 p-2.5">
                    <input name="slug" placeholder="slug" class="rounded-xl border border-ink-200 p-2.5">
                    <input name="contract_type" value="connectivity" class="rounded-xl border border-ink-200 p-2.5">
                </div>
                <textarea name="body" rows="6" placeholder="HTML con i placeholder elencati a destra" class="mt-3 w-full rounded-xl border border-ink-200 p-2.5 font-mono text-xs"></textarea>
                <input name="sections" placeholder="Sezioni (slug separati da virgola, nell'ordine desiderato)" class="mt-3 w-full rounded-xl border border-ink-200 p-2.5 text-sm">
                <button class="mt-3 rounded-lg bg-ink-800 px-3 py-2 text-sm text-white">Crea</button>
            </form>
        </div>
        <aside class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-ink-900">Placeholder disponibili</h3>
                <a href="{{ route('settings.document-placeholders.index') }}" class="text-xs text-brand-600">Gestisci</a>
            </div>
            @foreach ($placeholders as $category => $items)
                <h4 class="mt-4 text-xs font-semibold uppercase text-ink-500">{{ $category }}</h4>
                <ul class="mt-1 space-y-1 text-sm">@foreach ($items as $item)<li><code>@verbatim{{@endverbatim{{ $item->key }}@verbatim}}@endverbatim</code> <span class="text-ink-500">{{ $item->label }}@if($item->is_required) *@endif</span></li>@endforeach</ul>
            @endforeach

            <h3 class="mt-6 font-semibold text-ink-900">Sezioni di contratto</h3>
            <p class="mt-1 text-xs text-ink-500">Capitoli riusabili (es. "Condizioni generali", "SLA") da comporre nei template sopra. <a href="{{ route('settings.contract-sections.index') }}" class="text-brand-600">Gestiscile qui</a>.</p>
            <ul class="mt-2 space-y-1 text-sm">
                @foreach ($sections as $section)
                    <li><code>{{ $section->slug }}</code> <span class="text-ink-500">{{ $section->title }}</span></li>
                @endforeach
            </ul>
        </aside>
    </div>
@endsection
