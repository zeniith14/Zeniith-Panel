@extends('layouts.app')

@section('title', 'Selezione del personale')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <p class="text-sm"><a class="text-brand-600" href="{{ route('careers.index') }}">Apri la pagina pubblica</a></p>
        <div class="{{ $card }} space-y-1 text-sm">
            <h2 class="font-semibold">Posizioni</h2>
            @forelse ($positions as $position)
                <details class="border-t border-ink-100 py-1">
                    <summary class="cursor-pointer">{{ $position->title }} · {{ $position->applications_count }} candidature @unless ($position->is_published)· non pubblicata @endunless</summary>
                    <p class="mt-1"><a class="text-brand-600" href="{{ route('recruitment.index', ['position' => $position->id]) }}">Mostra solo queste candidature</a></p>
                    @can('recruitment.manage')
                        <form method="POST" action="{{ route('recruitment.positions.update', $position->id) }}" class="mt-2 grid gap-2 md:grid-cols-2">@csrf @method('PUT') @include('recruitment::_position')<div><button class="{{ $primary }}">Salva</button></div></form>
                    @endcan
                </details>
            @empty
                <p class="text-ink-500">Nessuna posizione.</p>
            @endforelse
            @can('recruitment.manage')
                <form method="POST" action="{{ route('recruitment.positions.store') }}" class="grid gap-2 border-t border-ink-100 pt-3 md:grid-cols-2">@csrf @include('recruitment::_position', ['position' => null])<div><button class="{{ $primary }}">Nuova posizione</button></div></form>
            @endcan
        </div>

        <div class="grid gap-3 md:grid-cols-3">
            @foreach (\Modules\Recruitment\Models\JobApplication::STAGES as $stage => $label)
                <section class="{{ $card }} space-y-2 text-sm" aria-label="{{ $label }}">
                    <h2 class="font-semibold">{{ $label }} <span class="text-ink-500">{{ $applications->get($stage)?->count() ?? 0 }}</span></h2>
                    @foreach ($applications->get($stage, []) as $application)
                        <details class="rounded-xl border border-ink-100 p-2">
                            <summary class="cursor-pointer"><strong>{{ $application->name }}</strong> <span aria-label="Voto {{ $application->rating }} su 3">{{ str_repeat('★', $application->rating) }}</span><span class="block text-ink-500">{{ $application->position->title }}</span></summary>
                            <p>{{ $application->email }} {{ $application->phone }}</p>
                            @if ($application->referrer)<p class="text-ink-500">Segnalata da {{ $application->referrer->name }}</p>@endif
                            @if ($application->message)<p class="whitespace-pre-line text-ink-600">{{ $application->message }}</p>@endif
                            @if ($application->cv_path)<p><a class="text-brand-600" href="{{ route('recruitment.cv', $application->id) }}">Curriculum</a></p>@endif
                            @can('recruitment.manage')
                                <form method="POST" action="{{ route('recruitment.applications.update', $application->id) }}" class="mt-2 space-y-2">
                                    @csrf @method('PUT')
                                    <label class="block">Fase<select name="stage" class="{{ $input }}">@foreach (\Modules\Recruitment\Models\JobApplication::STAGES as $key => $name)<option value="{{ $key }}" @selected($application->stage === $key)>{{ $name }}</option>@endforeach</select></label>
                                    <label class="block">Voto<select name="rating" class="{{ $input }}">@foreach (range(0, 3) as $value)<option value="{{ $value }}" @selected((int) $application->rating === $value)>{{ $value }}</option>@endforeach</select></label>
                                    <label class="block">Note interne<textarea name="notes" rows="2" class="{{ $input }}">{{ $application->notes }}</textarea></label>
                                    <button class="{{ $primary }}">Salva</button>
                                </form>
                                <form method="POST" action="{{ route('recruitment.applications.destroy', $application->id) }}" onsubmit="return confirm('Eliminare la candidatura e il curriculum?')">@csrf @method('DELETE')<button class="mt-1 text-critical-600">Elimina</button></form>
                            @endcan
                        </details>
                    @endforeach
                </section>
            @endforeach
        </div>
    </div>
@endsection
