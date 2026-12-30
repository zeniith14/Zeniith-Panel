@extends('layouts.public')

@section('title', $event->name)

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp

    <p class="text-ink-600">{{ $event->starts_at->format('d/m/Y H:i') }}{{ $event->location ? ' · '.$event->location : '' }}</p>
    <p class="whitespace-pre-line">{{ $event->description }}</p>
    @if (! $event->acceptsRegistrations())
        <p class="{{ $card }}">Le iscrizioni sono chiuse.</p>
    @elseif ($left === 0)
        <p class="{{ $card }}">I posti sono esauriti.</p>
    @else
        <form method="POST" action="{{ route('event-page.register', $event->slug) }}" class="space-y-3 {{ $card }}">
            @csrf
            @if ($left !== null)<p class="text-ink-600">Posti liberi: {{ $left }}</p>@endif
            <label class="block">Nome e cognome<input name="name" required maxlength="150" autocomplete="name" value="{{ old('name') }}" class="{{ $input }}"></label>
            <label class="block">Email<input type="email" name="email" required autocomplete="email" value="{{ old('email') }}" class="{{ $input }}"></label>
            <label class="block">Telefono<input name="phone" maxlength="60" autocomplete="tel" value="{{ old('phone') }}" class="{{ $input }}"></label>
            <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
            <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Iscriviti</button>
        </form>
    @endif
@endsection
