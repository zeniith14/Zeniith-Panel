@extends('layouts.app')

@section('title', 'Tipi di appuntamento')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $days = array_map(intval(...), old('working_days', $editing?->working_days ?? [1, 2, 3, 4, 5]));
        $staff = array_map(intval(...), old('staff', $editing?->staff->modelKeys() ?? []));
    @endphp
    <div class="space-y-4">
        <x-create-panel :title="$editing ? 'Modifica tipo' : 'Nuovo tipo'" :open="$errors->any() || (bool) $editing">
            <form method="POST" action="{{ $editing ? route('appointments.types.update', $editing) : route('appointments.types.store') }}" class="grid gap-3 rounded-2xl border border-ink-200 bg-white p-4 md:grid-cols-2">
                @csrf
                @if ($editing) @method('PUT') @endif
                <label class="text-sm">Nome<input name="name" required maxlength="100" value="{{ old('name', $editing?->name) }}" class="{{ $input }}"></label>
                <label class="text-sm">Durata in minuti<input type="number" name="duration_minutes" required min="5" max="480" value="{{ old('duration_minutes', $editing?->duration_minutes ?? 30) }}" class="{{ $input }}"></label>
                <label class="text-sm md:col-span-2">Descrizione per il cliente<textarea name="description" rows="2" maxlength="1000" class="{{ $input }}">{{ old('description', $editing?->description) }}</textarea></label>
                <label class="text-sm md:col-span-2">Dove<input name="location" maxlength="200" value="{{ old('location', $editing?->location) }}" class="{{ $input }}"></label>
                <fieldset class="md:col-span-2">
                    <legend class="text-sm">Giorni</legend>
                    <div class="flex flex-wrap gap-3 text-sm">
                        @foreach ([1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Gio', 5 => 'Ven', 6 => 'Sab', 7 => 'Dom'] as $day => $label)
                            <label class="flex items-center gap-1"><input type="checkbox" name="working_days[]" value="{{ $day }}" @checked(in_array($day, $days, true))> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <label class="text-sm">Dalle<input type="time" name="work_start" required value="{{ old('work_start', $editing?->work_start ?? '09:00') }}" class="{{ $input }}"></label>
                <label class="text-sm">Alle<input type="time" name="work_end" required value="{{ old('work_end', $editing?->work_end ?? '18:00') }}" class="{{ $input }}"></label>
                <label class="text-sm">Preavviso minimo (ore)<input type="number" name="min_notice_hours" required min="0" max="720" value="{{ old('min_notice_hours', $editing?->min_notice_hours ?? 12) }}" class="{{ $input }}"></label>
                <label class="text-sm">Prenotabile fino a (giorni)<input type="number" name="max_days_ahead" required min="1" max="180" value="{{ old('max_days_ahead', $editing?->max_days_ahead ?? 30) }}" class="{{ $input }}"></label>
                <fieldset class="md:col-span-2">
                    <legend class="text-sm">Chi li riceve</legend>
                    <div class="flex max-h-40 flex-wrap gap-x-4 gap-y-1 overflow-y-auto text-sm">
                        @foreach ($users as $user)
                            <label class="flex items-center gap-1.5"><input type="checkbox" name="staff[]" value="{{ $user->id }}" @checked(in_array($user->id, $staff, true))> {{ $user->name }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $editing?->is_public))> I clienti possono prenotare da soli</label>
                <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing?->is_active ?? true))> Attivo</label>
                <div class="md:col-span-2"><button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">{{ $editing ? 'Salva' : 'Crea' }}</button></div>
            </form>
        </x-create-panel>

        <a href="{{ route('appointments.index') }}" class="text-sm font-medium text-brand-600">Appuntamenti</a>
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <ul class="divide-y divide-ink-100 rounded-2xl border border-ink-200 bg-white px-4 text-sm">
            @forelse ($types as $type)
                <li class="py-2">
                    <p class="flex flex-wrap items-center justify-between gap-2"><strong class="text-ink-900">{{ $type->name }}{{ $type->is_active ? '' : ' (non attivo)' }}</strong><a href="{{ route('appointments.types', ['edit' => $type->id]) }}" class="font-medium text-brand-600">Modifica</a></p>
                    <p class="text-ink-600">{{ $type->duration_minutes }} minuti · {{ $type->staff->pluck('name')->implode(', ') }}</p>
                    @if ($type->is_public && $type->is_active)
                        <p class="text-ink-600">Link da dare ai clienti: <a href="{{ route('booking.show', $type->slug) }}" target="_blank" rel="noreferrer" class="break-all text-brand-600">{{ route('booking.show', $type->slug) }}</a></p>
                    @endif
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessun tipo di appuntamento.</li>
            @endforelse
        </ul>

    </div>
@endsection
