@extends('layouts.public')

@section('title', 'Contatti')

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    @include('website::site._nav')
    <form method="POST" action="{{ route('site.send') }}" class="space-y-3 {{ $card }}">
        @csrf
        <label class="block">Nome e cognome<input name="name" required maxlength="150" autocomplete="name" value="{{ old('name') }}" class="{{ $input }}"></label>
        <label class="block">Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}" class="{{ $input }}"></label>
        <label class="block">Telefono<input name="phone" maxlength="60" autocomplete="tel" value="{{ old('phone') }}" class="{{ $input }}"></label>
        <label class="block">Azienda<input name="company" maxlength="150" autocomplete="organization" value="{{ old('company') }}" class="{{ $input }}"></label>
        <label class="block">Messaggio<textarea name="message" rows="4" required maxlength="3000" class="{{ $input }}">{{ old('message') }}</textarea></label>
        <label class="flex items-start gap-2"><input type="checkbox" name="consent" value="1" required class="mt-1"> Acconsento al trattamento dei miei dati per essere ricontattato.</label>
        <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Invia</button>
    </form>
@endsection
