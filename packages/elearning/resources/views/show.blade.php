@extends('layouts.app')

@section('title', $course->title)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <a href="{{ route('courses.index') }}" class="text-sm text-brand-600">← Corsi</a>
        @if ($course->is_public && $course->is_published)<p class="text-sm">Pagina pubblica: <a class="text-brand-600" href="{{ route('course-page.show', $course->slug) }}">{{ route('course-page.show', $course->slug) }}</a></p>@endif
        @foreach ($course->lessons as $lesson)
            <details class="{{ $card }} text-sm">
                <summary class="cursor-pointer font-semibold">{{ $lesson->title }} @if (in_array($lesson->id, $done))<span class="zn-badge bg-ink-100 text-ink-600">Fatta</span>@endif</summary>
                <div class="mt-2 space-y-2 [&_a]:text-brand-600 [&_ul]:list-disc [&_ul]:pl-5">{{ $lesson->html() }}</div>
                @if ($lesson->video_url)<p><a class="text-brand-600" href="{{ $lesson->video_url }}" rel="noopener noreferrer" target="_blank">Guarda il video</a></p>@endif
                @if ($course->is_published && ! in_array($lesson->id, $done))<form method="POST" action="{{ route('courses.complete', [$course->id, $lesson->id]) }}">@csrf<button class="mt-2 {{ $primary }}">Ho finito questa lezione</button></form>@endif
                @can('courses.manage')
                    <form method="POST" action="{{ route('courses.lessons.update', [$course->id, $lesson->id]) }}" class="mt-3 space-y-2 border-t border-ink-100 pt-3">@csrf @method('PUT') @include('elearning::_lesson')<button class="{{ $primary }}">Salva lezione</button></form>
                @endcan
            </details>
        @endforeach
        @can('courses.manage')
            <details class="{{ $card }} text-sm"><summary class="cursor-pointer font-medium text-brand-600">Nuova lezione</summary>
                <form method="POST" action="{{ route('courses.lessons.store', $course->id) }}" class="mt-2 space-y-2">@csrf @include('elearning::_lesson', ['lesson' => null])<button class="{{ $primary }}">Aggiungi</button></form></details>
            <form method="POST" action="{{ route('courses.update', $course->id) }}" class="{{ $card }} space-y-2 text-sm">@csrf @method('PUT') @include('elearning::_course')<button class="{{ $primary }}">Salva corso</button></form>
            <div class="{{ $card }} text-sm"><h2 class="font-semibold">Chi lo sta seguendo</h2>
                @forelse ($followers as $follower)<p class="border-t border-ink-100 py-1">{{ $follower->name }} · {{ $follower->completed }} di {{ $course->lessons->count() }}</p>@empty<p class="text-ink-500">Nessuno per ora.</p>@endforelse
            </div>
        @endcan
    </div>
@endsection
