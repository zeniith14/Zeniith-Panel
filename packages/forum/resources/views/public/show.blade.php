@extends('layouts.public')

@section('title', $topic->title)

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    <p><a class="text-brand-600" href="{{ route('questions.index') }}">← Tutte le domande</a></p>
    <article class="{{ $card }}"><p class="text-ink-500">{{ $topic->author_name }}</p><p class="whitespace-pre-line">{{ $topic->body }}</p></article>
    @foreach ($replies->sortByDesc(fn ($reply) => $reply->id === $topic->solution_id) as $reply)
        <article class="{{ $card }}"><p class="text-ink-500">{{ $reply->author_name }} @if ($topic->solution_id === $reply->id)· <strong>Soluzione</strong>@endif</p><p class="whitespace-pre-line">{{ $reply->body }}</p></article>
    @endforeach
    @if ($topic->is_closed)
        <p class="{{ $card }}">La discussione è chiusa.</p>
    @else
        <form method="POST" action="{{ route('questions.reply', $topic->id) }}" class="space-y-3 {{ $card }}">
            @csrf
            <label class="block">La tua risposta<textarea name="body" rows="3" required maxlength="5000" class="{{ $input }}"></textarea></label>
            <label class="block">Il tuo nome<input name="author_name" required maxlength="150" class="{{ $input }}"></label>
            <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
            <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Rispondi</button>
        </form>
    @endif
@endsection
