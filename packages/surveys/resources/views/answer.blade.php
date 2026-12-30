@extends('layouts.public')

@section('title', $survey->title)

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp

    @if ($survey->introduction)<p class="whitespace-pre-line">{{ $survey->introduction }}</p>@endif
    @if (! $survey->is_open)
        <p class="{{ $card }}">Il sondaggio è chiuso.</p>
    @elseif (! session('answered'))
        <form method="POST" action="{{ route('survey-page.store', $survey->token) }}" class="space-y-4">
            @csrf
            @foreach ($survey->questions as $question)
                <fieldset class="{{ $card }}">
                    <legend class="font-semibold">{{ $question->label }}@if ($question->is_required) *@endif</legend>
                    @if ($question->type === 'text')
                        <textarea name="answers[{{ $question->id }}]" rows="3" aria-label="{{ $question->label }}" @required($question->is_required) class="{{ $input }}">{{ old('answers.'.$question->id) }}</textarea>
                    @elseif ($question->type === 'multiple')
                        @foreach ($question->options as $option)<label class="mr-3 inline-flex items-center gap-1"><input type="checkbox" name="answers[{{ $question->id }}][]" value="{{ $option }}" @checked(in_array($option, (array) old('answers.'.$question->id), true))> {{ $option }}</label>@endforeach
                    @else
                        @foreach ($question->type === 'rating' ? ['1', '2', '3', '4', '5'] : $question->options as $option)<label class="mr-3 inline-flex items-center gap-1"><input type="radio" name="answers[{{ $question->id }}]" value="{{ $option }}" @required($question->is_required) @checked(old('answers.'.$question->id) === $option)> {{ $option }}</label>@endforeach
                    @endif
                </fieldset>
            @endforeach
            <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
            <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Invia</button>
        </form>
    @endif
@endsection
