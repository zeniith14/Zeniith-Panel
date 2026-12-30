@extends('layouts.app')

@section('title', 'Flotta')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @can('fleet.manage')
            @php $users = \App\Models\User::query()->orderBy('name')->get(['id', 'name']); $vehicle = null; @endphp
            <x-create-panel title="Nuovo veicolo" :open="$errors->any()">
                <form method="POST" action="{{ route('fleet.store') }}" class="grid gap-3 {{ $card }} md:grid-cols-2">
                    @csrf
                    @include('fleet::_form')
                    <div class="md:col-span-2"><button class="{{ $primary }}">Aggiungi</button></div>
                </form>
            </x-create-panel>
        @endcan

        @if ($expiring->isNotEmpty())
            <div class="{{ $card }} text-sm">
                <h2 class="font-semibold text-ink-900">Scadenze entro 30 giorni</h2>
                @foreach ($expiring as $deadline)
                    <p class="flex justify-between border-t border-ink-100 py-1">
                        <a class="text-brand-600" href="{{ route('fleet.show', $deadline->vehicle_id) }}">{{ $deadline->vehicle->plate }} · {{ \Modules\Fleet\Models\Deadline::KINDS[$deadline->kind] }}</a>
                        <span @class(['font-semibold text-critical-700' => $deadline->due_on->lt($today)])>{{ $deadline->due_on->format('d/m/Y') }}@if ($deadline->due_on->lt($today)) (scaduta)@endif</span>
                    </p>
                @endforeach
            </div>
        @endif

        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($vehicles as $vehicle)
                <li class="flex flex-wrap gap-3 py-2">
                    <a href="{{ route('fleet.show', $vehicle->id) }}" class="mr-auto font-semibold text-brand-600">{{ $vehicle->plate }} · {{ $vehicle->model }}</a>
                    <span class="text-ink-500">{{ $vehicle->driver?->name ?? 'Senza autista' }} · {{ number_format($vehicle->odometer, 0, ',', '.') }} km · spese € {{ number_format((float) $vehicle->cost_total, 2, ',', '.') }}</span>
                    @unless ($vehicle->is_active)<span class="zn-badge bg-ink-100 text-ink-500">Fuori uso</span>@endunless
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessun veicolo.</li>
            @endforelse
        </ul>
        {{ $vehicles->links() }}

    </div>
@endsection
