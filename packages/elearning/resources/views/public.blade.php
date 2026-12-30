@extends('layouts.public')

@section('title', $course->title)

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    <p>{{ $course->summary }}</p>
    @foreach ($course->lessons as $lesson)
        <details class="{{ $card }}"><summary class="cursor-pointer font-semibold">{{ $lesson->title }}</summary><div class="mt-2 space-y-2">{{ $lesson->html() }}</div>
            @if ($lesson->video_url)<p><a class="text-brand-600" href="{{ $lesson->video_url }}" rel="noopener noreferrer" target="_blank">Guarda il video</a></p>@endif</details>
    @endforeach
@endsection
