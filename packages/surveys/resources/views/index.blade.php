@extends('layouts.app')

@section('title', 'Sondaggi')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($surveys as $survey)
                <li class="flex flex-wrap gap-3 py-2"><a href="{{ route('surveys.show', $survey->id) }}" class="mr-auto font-semibold text-brand-600">{{ $survey->title }}</a>
                    <span class="text-ink-500">{{ $survey->responses_count }} risposte · {{ $survey->is_open ? 'aperto' : 'chiuso' }}</span></li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessun sondaggio.</li>
            @endforelse
        </ul>
        {{ $surveys->links() }}
        @can('surveys.manage')
            <form method="POST" action="{{ route('surveys.store') }}" class="{{ $card }} space-y-2 text-sm">
                @csrf
                <label class="block">Titolo<input name="title" required maxlength="150" class="{{ $input }}"></label>
                <label class="block">Introduzione<textarea name="introduction" rows="2" class="{{ $input }}"></textarea></label>
                <button class="{{ $primary }}">Crea sondaggio</button>
            </form>
        @endcan
    </div>
@endsection
