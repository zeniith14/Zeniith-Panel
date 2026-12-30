@extends('layouts.public')

@section('title', $position->title)

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp

    <p class="text-ink-600">{{ $position->location }}</p>
    <p class="whitespace-pre-line">{{ $position->description }}</p>
    <form method="POST" action="{{ route('careers.apply', $position->slug) }}" enctype="multipart/form-data" class="space-y-3 {{ $card }}">
        @csrf
        <label class="block">Nome e cognome<input name="name" required maxlength="150" autocomplete="name" value="{{ old('name') }}" class="{{ $input }}"></label>
        <label class="block">Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}" class="{{ $input }}"></label>
        <label class="block">Telefono<input name="phone" maxlength="60" autocomplete="tel" value="{{ old('phone') }}" class="{{ $input }}"></label>
        <label class="block">Presentati<textarea name="message" rows="3" maxlength="3000" class="{{ $input }}">{{ old('message') }}</textarea></label>
        <label class="block">Curriculum (PDF o Word, massimo 5 MB)<input type="file" name="cv" accept=".pdf,.doc,.docx,.odt" class="{{ $input }}"></label>
        <label class="flex items-start gap-2"><input type="checkbox" name="consent" value="1" required class="mt-1"> Acconsento al trattamento dei miei dati per questa selezione.</label>
        <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Invia candidatura</button>
    </form>
@endsection
