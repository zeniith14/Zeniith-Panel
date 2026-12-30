@extends('layouts.app')

@section('title', $vehicle->plate)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <a href="{{ route('fleet.index') }}" class="text-sm text-brand-600">← Flotta</a>
        @can('fleet.manage')
            <form method="POST" action="{{ route('fleet.update', $vehicle->id) }}" class="grid gap-3 {{ $card }} md:grid-cols-2">
                @csrf @method('PUT')
                @include('fleet::_form')
                <div class="md:col-span-2"><button class="{{ $primary }}">Salva</button></div>
            </form>
        @else
            <p class="{{ $card }} text-sm">{{ $vehicle->model }} · {{ $vehicle->driver?->name ?? 'Senza autista' }} · {{ $vehicle->odometer }} km</p>
        @endcan

        <div class="{{ $card }} text-sm">
            <h2 class="font-semibold">Scadenze</h2>
            @forelse ($vehicle->deadlines as $deadline)
                <div class="flex flex-wrap items-center gap-3 border-t border-ink-100 py-1">
                    <span class="mr-auto">{{ \Modules\Fleet\Models\Deadline::KINDS[$deadline->kind] }} · {{ $deadline->due_on->format('d/m/Y') }}
                        @if ($deadline->done_on)<span class="zn-badge bg-ink-100 text-ink-500">Fatta il {{ $deadline->done_on->format('d/m/Y') }}</span>
                        @elseif ($deadline->due_on->lt($today))<span class="zn-badge bg-critical-50 text-critical-700">Scaduta</span>@endif</span>
                    @if (! $deadline->done_on)
                        @can('fleet.manage')<form method="POST" action="{{ route('fleet.deadlines.done', $deadline->id) }}">@csrf<button class="font-medium text-brand-600">Segna fatta</button></form>@endcan
                    @endif
                </div>
            @empty
                <p class="text-ink-500">Nessuna scadenza.</p>
            @endforelse
            @can('fleet.manage')
                <form method="POST" action="{{ route('fleet.deadlines.store', $vehicle->id) }}" class="mt-3 flex flex-wrap items-end gap-2">
                    @csrf
                    <label>Tipo<select name="kind" class="{{ $input }}">@foreach (\Modules\Fleet\Models\Deadline::KINDS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                    <label>Scade il<input type="date" name="due_on" required class="{{ $input }}"></label>
                    <label>Si ripete ogni (mesi)<input type="number" min="1" max="120" name="repeat_months" class="{{ $input }}"></label>
                    <button class="{{ $primary }}">Aggiungi scadenza</button>
                </form>
            @endcan
        </div>

        <div class="{{ $card }} text-sm">
            <h2 class="font-semibold">Interventi e costi</h2>
            @forelse ($vehicle->services as $service)
                <p class="flex justify-between border-t border-ink-100 py-1"><span>{{ $service->performed_on->format('d/m/Y') }} · {{ $service->description }}@if ($service->odometer) · {{ $service->odometer }} km @endif</span><strong>€ {{ number_format((float) $service->cost, 2, ',', '.') }}</strong></p>
            @empty
                <p class="text-ink-500">Nessun intervento.</p>
            @endforelse
            @can('fleet.manage')
                <form method="POST" action="{{ route('fleet.services.store', $vehicle->id) }}" class="mt-3 flex flex-wrap items-end gap-2">
                    @csrf
                    <label>Data<input type="date" name="performed_on" required class="{{ $input }}"></label>
                    <label>Cosa<input name="description" required maxlength="255" class="{{ $input }}"></label>
                    <label>Costo €<input type="number" step="0.01" min="0" name="cost" class="{{ $input }}"></label>
                    <label>Km<input type="number" min="0" name="odometer" class="{{ $input }}"></label>
                    <button class="{{ $primary }}">Registra</button>
                </form>
            @endcan
        </div>
    </div>
@endsection
