@extends('appointments::booking.layout')

@section('title', $appointment->type->name)

@section('content')
    <div class="space-y-3 rounded-2xl border border-ink-200 bg-white p-4">
        <p class="text-ink-900">{{ $appointment->starts_at->format('d/m/Y') }} alle {{ $appointment->starts_at->format('H:i') }}{{ $appointment->type->location ? ' · '.$appointment->type->location : '' }}</p>
        @if ($appointment->status === 'cancelled')
            <p class="font-semibold text-danger-600">Annullato</p>
        @elseif ($canChange)
            @error('slot')<p role="alert" class="text-danger-600">{{ $message }}</p>@enderror
            @if ($choices !== [])
                <form method="POST" action="{{ $moveUrl }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="grow">Sposta a
                        <select name="slot" required class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2">
                            <option value="">Scegli un altro orario</option>
                            @foreach ($choices as $day => $slots)
                                <optgroup label="{{ ucfirst(\Illuminate\Support\Carbon::parse($day)->locale('it')->translatedFormat('l j F')) }}">
                                    @foreach ($slots as $slot)<option value="{{ $day }} {{ $slot }}">{{ \Illuminate\Support\Carbon::parse($day)->format('d/m') }} alle {{ $slot }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </label>
                    <button class="rounded-xl border border-ink-200 px-4 py-2 font-semibold">Sposta</button>
                </form>
            @endif
            <form method="POST" action="{{ $cancelUrl }}">
                @csrf
                <button class="rounded-xl border border-danger-200 px-4 py-2 font-semibold text-danger-600">Annulla l’appuntamento</button>
            </form>
        @endif
    </div>
@endsection
