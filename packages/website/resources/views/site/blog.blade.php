@extends('layouts.public')

@section('title', 'Blog')

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    @include('website::site._nav')
    @forelse ($posts as $post)
        <article class="{{ $card }}"><h2 class="font-semibold"><a class="text-brand-600" href="{{ route('site.page', $post->slug) }}">{{ $post->title }}</a></h2><p class="text-ink-500">{{ $post->published_at?->toDisplayTimezone()->format('d/m/Y') }}</p><p>{{ $post->summary }}</p></article>
    @empty
        <p class="{{ $card }}">Ancora nessun articolo.</p>
    @endforelse
    {{ $posts->links() }}
@endsection
