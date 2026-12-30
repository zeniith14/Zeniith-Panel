@extends('layouts.app')

@section('title', $survey->title)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <a href="{{ route('surveys.index') }}" class="text-sm text-brand-600">← Sondaggi</a>
        @if ($survey->is_open)<p class="text-sm">Link per rispondere: <a class="text-brand-600 break-all" href="{{ route('survey-page.show', $survey->token) }}">{{ route('survey-page.show', $survey->token) }}</a></p>@endif
        @can('surveys.manage')
            <form method="POST" action="{{ route('surveys.update', $survey->id) }}" class="{{ $card }} space-y-2 text-sm">
                @csrf @method('PUT')
                <label class="block">Titolo<input name="title" required maxlength="150" value="{{ $survey->title }}" class="{{ $input }}"></label>
                <label class="block">Introduzione<textarea name="introduction" rows="2" class="{{ $input }}">{{ $survey->introduction }}</textarea></label>
                <label class="flex items-center gap-1.5"><input type="checkbox" name="is_open" value="1" @checked($survey->is_open)> Aperto alle risposte</label>
                <button class="{{ $primary }}">Salva</button>
            </form>
        @endcan
        <p class="text-sm text-ink-500">{{ $survey->responses_count }} risposte</p>
        @foreach ($results as $result)
            <div class="{{ $card }} text-sm">
                <div class="flex gap-3"><h2 class="mr-auto font-semibold">{{ $result['question']->label }}</h2>
                    @if ($survey->responses_count === 0)
                        @can('surveys.manage')<form method="POST" action="{{ route('surveys.questions.destroy', [$survey->id, $result['question']->id]) }}">@csrf @method('DELETE')<button class="text-critical-600">Togli</button></form>@endcan
                    @endif
                </div>
                @if ($result['average'] !== null)<p>Media {{ number_format($result['average'], 2, ',', '') }} su 5</p>@endif
                @foreach ($result['counts'] as $choice => $count)
                    <p class="flex justify-between border-t border-ink-100 py-1"><span>{{ $choice }}</span><span>{{ $count }}</span></p>
                @endforeach
                @foreach ($result['texts'] as $text)<p class="whitespace-pre-line border-t border-ink-100 py-1">{{ $text }}</p>@endforeach
            </div>
        @endforeach
        @can('surveys.manage')
            @if ($survey->responses_count === 0)
                <form method="POST" action="{{ route('surveys.questions.store', $survey->id) }}" class="{{ $card }} space-y-2 text-sm">
                    @csrf
                    <label class="block">Domanda<input name="label" required maxlength="300" value="{{ old('label') }}" class="{{ $input }}"></label>
                    <label class="block">Tipo<select name="type" class="{{ $input }}">@foreach (\Modules\Surveys\Models\Question::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type') === $key)>{{ $label }}</option>@endforeach</select></label>
                    <label class="block">Opzioni, una per riga (solo per le scelte)<textarea name="options" rows="3" class="{{ $input }}">{{ old('options') }}</textarea></label>
                    <label class="flex items-center gap-1.5"><input type="checkbox" name="is_required" value="1" checked> Obbligatoria</label>
                    <button class="{{ $primary }}">Aggiungi domanda</button>
                </form>
            @endif
        @endcan
    </div>
@endsection
