@extends('layouts.public')

@section('title', 'Lavora con noi')

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp

    @forelse ($positions as $position)
        <a href="{{ route('careers.show', $position->slug) }}" class="block {{ $card }}"><strong class="text-brand-600">{{ $position->title }}</strong><span class="block text-ink-600">{{ $position->location }}</span></a>
    @empty
        <p class="{{ $card }}">Al momento non ci sono posizioni aperte.</p>
    @endforelse
@endsection
