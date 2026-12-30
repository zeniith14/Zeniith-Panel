@extends('layouts.public')

@section('title', 'Domande e risposte')

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    <form method="GET" class="flex gap-2"><input type="search" name="search" value="{{ $search }}" aria-label="Cerca" placeholder="Cerca tra le domande" class="{{ $input }}"><button class="rounded-xl border border-ink-200 px-3 font-semibold">Cerca</button></form>
    @forelse ($topics as $topic)
        <a href="{{ route('questions.show', $topic->id) }}" class="block {{ $card }}"><strong class="text-brand-600">{{ $topic->title }}</strong><span class="block text-ink-500">{{ $topic->replies_count }} risposte</span></a>
    @empty
        <p class="{{ $card }}">Ancora nessuna domanda.</p>
    @endforelse
    {{ $topics->links() }}
    <form method="POST" action="{{ route('questions.store') }}" class="space-y-3 {{ $card }}">
        @csrf
        <h2 class="font-semibold">Fai una domanda</h2>
        <label class="block">Titolo<input name="title" required maxlength="200" value="{{ old('title') }}" class="{{ $input }}"></label>
        <label class="block">Spiega<textarea name="body" rows="4" required maxlength="5000" class="{{ $input }}">{{ old('body') }}</textarea></label>
        <label class="block">Il tuo nome<input name="author_name" required maxlength="150" value="{{ old('author_name') }}" class="{{ $input }}"></label>
        <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Invia</button>
    </form>
@endsection
