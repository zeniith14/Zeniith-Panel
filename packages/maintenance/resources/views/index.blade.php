@extends('layouts.app')

@section('title', 'Manutenzione')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('maintenance.store') }}" class="grid gap-3 {{ $card }} text-sm md:grid-cols-2">
            @csrf
            <h2 class="font-semibold md:col-span-2">Segnala un guasto</h2>
            <label>Cosa succede<input name="title" required maxlength="200" value="{{ old('title') }}" class="{{ $input }}"></label>
            <label>Attrezzatura<select name="equipment_id" class="{{ $input }}"><option value="">Nessuna in particolare</option>@foreach ($equipment->where('is_active', true) as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
            <label class="md:col-span-2">Dettagli<textarea name="description" rows="2" class="{{ $input }}">{{ old('description') }}</textarea></label>
            <div class="md:col-span-2"><button class="{{ $primary }}">Invia</button></div>
        </form>

        <nav class="flex gap-3 text-sm" aria-label="Filtro richieste">
            <a href="{{ route('maintenance.index') }}" @class(['font-semibold text-brand-600' => ! $closed])>Aperte</a>
            <a href="{{ route('maintenance.index', ['closed' => 1]) }}" @class(['font-semibold text-brand-600' => $closed])>Chiuse</a>
        </nav>

        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($requests as $row)
                <li class="py-2">
                    <p><strong>{{ $row->title }}</strong> <span class="zn-badge bg-ink-100 text-ink-500">{{ \Modules\Maintenance\Models\MaintenanceRequest::STAGES[$row->stage] }}</span>
                        @if ($row->kind === 'preventive')<span class="zn-badge bg-warning-50 text-warning-700">Periodica</span>@endif</p>
                    <p class="text-ink-500">{{ collect([$row->equipment?->name, $row->requester?->name, $row->assignee ? 'a '.$row->assignee->name : null, $row->scheduled_on?->format('d/m/Y')])->filter()->implode(' · ') }}</p>
                    @if ($row->description)<p>{{ $row->description }}</p>@endif
                    @if ($manages)
                        <form method="POST" action="{{ route('maintenance.update', $row->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                            @csrf @method('PUT')
                            <label>Fase<select name="stage" class="{{ $input }}">@foreach (\Modules\Maintenance\Models\MaintenanceRequest::STAGES as $key => $label)<option value="{{ $key }}" @selected($row->stage === $key)>{{ $label }}</option>@endforeach</select></label>
                            <label>Assegnata a<select name="assignee_id" class="{{ $input }}"><option value="">Nessuno</option>@foreach ($users as $person)<option value="{{ $person->id }}" @selected($row->assignee_id === $person->id)>{{ $person->name }}</option>@endforeach</select></label>
                            <label>Programmata il<input type="date" name="scheduled_on" value="{{ $row->scheduled_on?->toDateString() }}" class="{{ $input }}"></label>
                            <button class="rounded-xl border border-ink-200 px-3 py-2 font-semibold">Aggiorna</button>
                        </form>
                    @endif
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessuna richiesta.</li>
            @endforelse
        </ul>
        {{ $requests->links() }}

        @if ($manages)
            <div class="{{ $card }} space-y-2 text-sm">
                <h2 class="font-semibold">Attrezzature</h2>
                @foreach ($equipment as $item)
                    <details class="border-t border-ink-100 py-1">
                        <summary class="cursor-pointer">{{ $item->name }}@if ($item->next_on) · prossima il {{ $item->next_on->format('d/m/Y') }}@endif @unless ($item->is_active)· non in uso @endunless</summary>
                        <form method="POST" action="{{ route('maintenance.equipment.update', $item->id) }}" class="mt-2 grid gap-2 md:grid-cols-3">
                            @csrf @method('PUT')
                            @include('maintenance::_equipment')
                            <div><button class="{{ $primary }}">Salva</button></div>
                        </form>
                    </details>
                @endforeach
                <form method="POST" action="{{ route('maintenance.equipment.store') }}" class="grid gap-2 border-t border-ink-100 pt-3 md:grid-cols-3">
                    @csrf
                    @include('maintenance::_equipment', ['item' => null])
                    <div><button class="{{ $primary }}">Aggiungi attrezzatura</button></div>
                </form>
            </div>
        @endif
    </div>
@endsection
