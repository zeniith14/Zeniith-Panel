@extends('layouts.app')

@section('title', 'Riparazioni')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @can('repairs.manage')
            @php $repair = null; @endphp
            <x-create-panel title="Nuova riparazione" :open="$errors->any()">
                <form method="POST" action="{{ route('repairs.store') }}" class="grid gap-3 {{ $card }} text-sm md:grid-cols-2">
                    @csrf
                    <label class="md:col-span-2">Cliente<select name="customer_id" required class="{{ $input }}"><option value="">Scegli</option>@foreach ($customers as $customer)<option value="{{ $customer->id }}" @selected((int) old('customer_id') === $customer->id)>{{ $customer->name }}</option>@endforeach</select></label>
                    @include('repairs::_form')
                    <div class="md:col-span-2"><button class="{{ $primary }}">Apri scheda</button></div>
                </form>
            </x-create-panel>
        @endcan

        <form method="GET" class="flex flex-wrap gap-2">
            <input type="search" name="search" value="{{ $search }}" placeholder="Numero, matricola, apparecchio" aria-label="Cerca" class="{{ $input }} max-w-xs">
            <select name="status" aria-label="Stato" class="{{ $input }} max-w-xs"><option value="">Aperte</option>@foreach (\Modules\Repairs\Models\Repair::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select>
            <button class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold">Cerca</button>
        </form>
        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($repairs as $row)
                <li class="flex flex-wrap gap-3 py-2">
                    <a href="{{ route('repairs.show', $row) }}" class="mr-auto font-semibold text-brand-600">{{ $row->number }} · {{ $row->device }}</a>
                    <span class="text-ink-500">{{ $row->customer->name }}</span>
                    <span class="zn-badge bg-ink-100 text-ink-600">{{ \Modules\Repairs\Models\Repair::STATUSES[$row->status] }}</span>
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessuna riparazione.</li>
            @endforelse
        </ul>
        {{ $repairs->links() }}
    </div>
@endsection
