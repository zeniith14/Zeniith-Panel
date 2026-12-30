@extends('layouts.app')

@section('title', 'Corsi')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @can('courses.manage')
            <x-create-panel title="Nuovo corso" :open="$errors->any()">
                <form method="POST" action="{{ route('courses.store') }}" class="{{ $card }} space-y-2 text-sm">@csrf @include('elearning::_course', ['course' => null])<button class="{{ $primary }}">Crea</button></form>
            </x-create-panel>
        @endcan

        <div class="grid gap-3 md:grid-cols-2">
            @forelse ($courses as $course)
                <a href="{{ route('courses.show', $course->id) }}" class="{{ $card }} block text-sm">
                    <strong class="text-brand-600">{{ $course->title }}</strong> @unless ($course->is_published)<span class="zn-badge bg-ink-100 text-ink-500">Bozza</span>@endunless
                    <span class="block text-ink-600">{{ $course->summary }}</span>
                    <progress max="100" value="{{ $progress[$course->id] }}" class="mt-2 h-2 w-full" aria-label="Avanzamento"></progress>
                    <span class="text-ink-500">{{ $course->lessons->count() }} lezioni · {{ $progress[$course->id] }}%</span>
                </a>
            @empty
                <p class="{{ $card }} text-sm text-ink-500">Nessun corso.</p>
            @endforelse
        </div>
    </div>
@endsection
