@extends('appointments::booking.layout')

@section('title', $type->name)

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 px-3 py-2'; @endphp
    <p class="text-ink-600">{{ $type->duration_minutes }} minuti{{ $type->location ? ' · '.$type->location : '' }}</p>
    @if ($type->description)<p class="whitespace-pre-line text-ink-700">{{ $type->description }}</p>@endif

    <form method="GET" class="flex items-end gap-2 rounded-2xl border border-ink-200 bg-white p-4">
        <label class="grow">Giorno<input type="date" name="date" value="{{ $date }}" min="{{ $today->toDateString() }}" max="{{ $today->copy()->addDays($type->max_days_ahead)->toDateString() }}" class="{{ $input }}"></label>
        <button class="rounded-xl border border-ink-200 px-3 py-2 font-semibold">Mostra orari</button>
    </form>

    @if ($slots === [])
        <p class="rounded-2xl border border-ink-200 bg-white p-4 text-ink-600">Nessun orario libero in questo giorno.</p>
    @else
        <form method="POST" action="{{ route('booking.store', $type->slug) }}" class="space-y-3 rounded-2xl border border-ink-200 bg-white p-4">
            @csrf
            <input type="hidden" name="date" value="{{ $date }}">
            <fieldset>
                <legend class="font-semibold text-ink-900">Orari liberi</legend>
                <div class="mt-2 grid grid-cols-4 gap-2">
                    @foreach ($slots as $slot)
                        <label class="flex items-center justify-center gap-1 rounded-xl border border-ink-200 py-2 tabular-nums has-checked:border-brand-600 has-checked:bg-brand-50"><input type="radio" name="time" value="{{ $slot }}" required @checked(old('time') === $slot)> {{ $slot }}</label>
                    @endforeach
                </div>
            </fieldset>
            <label class="block">Nome e cognome<input name="contact_name" required maxlength="150" autocomplete="name" value="{{ old('contact_name') }}" class="{{ $input }}"></label>
            <label class="block">Email<input type="email" name="contact_email" required autocomplete="email" value="{{ old('contact_email') }}" class="{{ $input }}"></label>
            <label class="block">Telefono<input name="contact_phone" maxlength="60" autocomplete="tel" value="{{ old('contact_phone') }}" class="{{ $input }}"></label>
            <label class="block">Note<textarea name="notes" rows="2" maxlength="1000" class="{{ $input }}">{{ old('notes') }}</textarea></label>
            <div class="hidden" aria-hidden="true"><label>Sito<input name="website" tabindex="-1" autocomplete="off"></label></div>
            <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 font-semibold text-white">Prenota</button>
        </form>
    @endif
@endsection
