@extends('layouts.app')

@section('title', 'Sito web')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <p class="text-sm"><a class="text-brand-600" href="{{ route('site.home') }}">Apri il sito</a></p>
        <div class="{{ $card }} text-sm">
            <h2 class="font-semibold">Pagine e articoli</h2>
            @foreach ($pages as $page)
                <details class="border-t border-ink-100 py-1">
                    <summary class="cursor-pointer">{{ $page->kind === 'post' ? 'Articolo' : 'Pagina' }} · {{ $page->title }} @unless ($page->is_published)· bozza @endunless</summary>
                    <form method="POST" action="{{ route('website.update', $page->id) }}" class="mt-2 space-y-2">@csrf @method('PUT') @include('website::_page')<button class="{{ $primary }}">Salva</button></form>
                    <form method="POST" action="{{ route('website.destroy', $page->id) }}" onsubmit="return confirm('Eliminare?')">@csrf @method('DELETE')<button class="mt-1 text-critical-600">Elimina</button></form>
                </details>
            @endforeach
            <details class="border-t border-ink-100 py-1"><summary class="cursor-pointer font-medium text-brand-600">Nuova pagina o articolo</summary>
                <form method="POST" action="{{ route('website.store') }}" class="mt-2 space-y-2">@csrf @include('website::_page', ['page' => null])<button class="{{ $primary }}">Crea</button></form>
            </details>
        </div>
        <div class="{{ $card }} text-sm">
            <h2 class="font-semibold">Messaggi dal sito</h2>
            @forelse ($messages as $message)
                <div class="border-t border-ink-100 py-2">
                    <p><strong @class(['text-ink-500' => $message->read_at])>{{ $message->name }}</strong> · {{ $message->email }} {{ $message->phone }} · {{ $message->created_at->toDisplayTimezone()->format('d/m/Y H:i') }}</p>
                    <p class="whitespace-pre-line">{{ $message->message }}</p>
                    @unless ($message->read_at)<form method="POST" action="{{ route('website.read', $message->id) }}">@csrf<button class="font-medium text-brand-600">Segna come letto</button></form>@endunless
                </div>
            @empty
                <p class="text-ink-500">Nessun messaggio.</p>
            @endforelse
        </div>
    </div>
@endsection
