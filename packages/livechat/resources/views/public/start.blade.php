@extends('layouts.public')

@section('title', 'Scrivici')

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    <form method="POST" action="{{ route('chat.open') }}" class="space-y-3 {{ $card }}">
        @csrf
        <label class="block">Come ti chiami<input name="visitor_name" required maxlength="150" autocomplete="name" value="{{ old('visitor_name') }}" class="{{ $input }}"></label>
        <label class="block">Email (se vuoi una risposta più tardi)<input type="email" name="visitor_email" maxlength="255" autocomplete="email" value="{{ old('visitor_email') }}" class="{{ $input }}"></label>
        <label class="block">Di cosa hai bisogno<textarea name="body" rows="3" required maxlength="2000" class="{{ $input }}">{{ old('body') }}</textarea></label>
        <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Inizia la chat</button>
    </form>
@endsection
