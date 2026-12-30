@extends('layouts.app')

@section('title', 'Appuntamenti')

@section('content')
    @php $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="space-y-4">
        @can('appointments.edit')
            @if ($types->isNotEmpty())
                <x-create-panel title="Nuovo appuntamento" :open="$errors->any()">
                    <form method="POST" action="{{ route('appointments.store') }}" class="grid gap-3 rounded-2xl border border-ink-200 bg-white p-4 md:grid-cols-3">
                        @csrf
                        <label class="text-sm">Tipo<select name="appointment_type_id" required class="{{ $input }}">@foreach ($types as $type)<option value="{{ $type->id }}" @selected((int) old('appointment_type_id') === $type->id)>{{ $type->name }} ({{ $type->duration_minutes }} min)</option>@endforeach</select></label>
                        <label class="text-sm">Con<select name="user_id" required class="{{ $input }}">@foreach ($users as $user)<option value="{{ $user->id }}" @selected((int) old('user_id', auth()->id()) === $user->id)>{{ $user->name }}</option>@endforeach</select></label>
                        <label class="text-sm">Quando<input type="datetime-local" name="starts_at" required value="{{ old('starts_at') }}" class="{{ $input }}"></label>
                        @if ($customers->isNotEmpty())
                            <label class="text-sm">Cliente<select name="customer_id" class="{{ $input }}"><option value="">Non in anagrafica</option>@foreach ($customers as $customer)<option value="{{ $customer->id }}" @selected((int) old('customer_id') === $customer->id)>{{ $customer->name }}</option>@endforeach</select></label>
                        @endif
                        <label class="text-sm">Nome del contatto<input name="contact_name" maxlength="150" value="{{ old('contact_name') }}" class="{{ $input }}"></label>
                        <label class="text-sm">Email<input type="email" name="contact_email" value="{{ old('contact_email') }}" class="{{ $input }}"></label>
                        <label class="text-sm">Telefono<input name="contact_phone" maxlength="60" value="{{ old('contact_phone') }}" class="{{ $input }}"></label>
                        <label class="text-sm md:col-span-2">Note<input name="notes" maxlength="1000" value="{{ old('notes') }}" class="{{ $input }}"></label>
                        <label class="flex items-center gap-1.5 text-sm md:col-span-3"><input type="checkbox" name="send_email" value="1" checked> Manda la conferma per email</label>
                        <div><button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Fissa</button></div>
                    </form>
                @else
                    <p class="text-sm text-ink-600">Per fissare un appuntamento crea prima un tipo in “Tipi e orari”.</p>
                @endif
                </x-create-panel>
        @endcan

        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <div class="flex flex-wrap items-center gap-2 text-sm">
            <a href="{{ route('appointments.index', ['week' => $monday->copy()->subWeek()->toDateString()]) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2">Settimana prima</a>
            <strong class="text-ink-900">{{ $monday->format('d/m') }} - {{ $monday->copy()->addDays(6)->format('d/m/Y') }}</strong>
            <a href="{{ route('appointments.index', ['week' => $monday->copy()->addWeek()->toDateString()]) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2">Settimana dopo</a>
            @can('appointments.configure')<a href="{{ route('appointments.types') }}" class="ml-auto font-medium text-brand-600">Tipi e orari</a>@endcan
        </div>

        <div class="grid gap-3 md:grid-cols-7">
            @for ($i = 0; $i < 7; $i++)
                @php $day = $monday->copy()->addDays($i); @endphp
                <section class="rounded-2xl border border-ink-200 bg-white p-2 {{ $days->has($day->toDateString()) ? '' : 'hidden md:block' }}">
                    <h2 class="text-xs font-semibold text-ink-600">{{ ucfirst($day->locale('it')->translatedFormat('D j')) }}</h2>
                    <ul class="mt-1 space-y-2">
                        @foreach ($days->get($day->toDateString(), []) as $appointment)
                            <li class="rounded-xl border border-ink-100 p-2 text-xs {{ $appointment->status === 'cancelled' ? 'text-ink-400 line-through' : 'text-ink-700' }}">
                                <p class="font-semibold tabular-nums">{{ $appointment->starts_at->format('H:i') }}-{{ $appointment->ends_at->format('H:i') }}</p>
                                <p class="font-medium">{{ $appointment->customer?->name ?? $appointment->contact_name }}</p>
                                <p>{{ $appointment->type->name }}{{ $appointment->user ? ' · '.$appointment->user->name : '' }}</p>
                                @if ($appointment->contact_phone)<p>{{ $appointment->contact_phone }}</p>@endif
                                @if ($appointment->notes)<p class="break-words">{{ $appointment->notes }}</p>@endif
                                @if ($appointment->status === 'confirmed')
                                    @can('appointments.edit')
                                        <form method="POST" action="{{ route('appointments.cancel', $appointment) }}" onsubmit="return confirm('Annullare l’appuntamento?')">
                                            @csrf
                                            <input type="hidden" name="send_email" value="1">
                                            <button class="mt-1 font-medium text-danger-600">Annulla</button>
                                        </form>
                                        <details class="mt-1">
                                            <summary class="cursor-pointer font-medium text-brand-600">Sposta</summary>
                                            <form method="POST" action="{{ route('appointments.move', $appointment) }}" class="mt-1 space-y-1">
                                                @csrf
                                                <input type="hidden" name="send_email" value="1">
                                                <input type="datetime-local" name="starts_at" required value="{{ $appointment->starts_at->format('Y-m-d\TH:i') }}" aria-label="Nuovo orario" class="w-full rounded border border-ink-200 px-1 py-0.5">
                                                <button class="font-medium text-brand-600">Conferma</button>
                                            </form>
                                        </details>
                                    @endcan
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endfor
        </div>

    </div>
@endsection
